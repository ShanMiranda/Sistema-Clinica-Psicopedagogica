<?php

namespace App\Services;

use App\Models\DocumentoPersonal;
use App\Models\PerfilPersonal;
use App\Models\Rol;
use App\Models\SolicitudRegistro;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;


class RegistroPersonal
{
    /**
     * Registro público de un especialista. La cuenta queda "pendiente" hasta que el coordinador la apruebe.
     *
     * @param  array<string, UploadedFile|UploadedFile[]>  $documentos
     */
    public function registrar(array $datos, array $documentos, ?UploadedFile $foto): SolicitudRegistro
    {
        $rol = Rol::where('clave', $datos['rol_solicitado'])->firstOrFail();
        abort_unless(in_array($rol->clave, config('clinica.roles_registrables'), true), 422);
        $this->exigirDocumentosDistintos($documentos);

        return DB::transaction(function () use ($datos, $documentos, $foto, $rol) {
            $usuario = Usuario::where('correo', $datos['correo'])->lockForUpdate()->first();
            if ($usuario && $usuario->estado !== 'rechazada') {
                throw ValidationException::withMessages(['correo' => 'Ya existe una cuenta con este correo.']);
            }

            // Una persona rechazada puede volver a solicitar con el mismo correo.
            $usuario ??= new Usuario(['correo' => $datos['correo']]);
            $usuario->contrasena = $datos['contrasena'];
            $usuario->estado = 'pendiente';
            $usuario->motivo_estado = null;
            $usuario->save();

            $perfil = PerfilPersonal::firstOrNew(['usuario_id' => $usuario->id]);
            $perfil->fill(collect($datos)->only([
                'nombre', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'sexo', 'curp', 'telefono', 'direccion',
                'licenciatura', 'matricula', 'semestre', 'modalidad', 'tipo_perfil', 'antecedentes',
            ])->all());
            $perfil->usuario_id = $usuario->id;
            $perfil->save();

            if ($foto) {
                $guardada = Archivos::guardar($foto, "personal/{$perfil->id}/foto", ['image/jpeg', 'image/png']);
                Archivos::eliminar($perfil->foto_ruta);
                $perfil->update(['foto_ruta' => $guardada['ruta']]);
            }

            $perfil->contactosEmergencia()->delete();
            foreach ($datos['contactos'] ?? [] as $c) {
                if (! empty($c['nombre'])) {
                    $perfil->contactosEmergencia()->create($c);
                }
            }
            $perfil->areas()->sync($datos['areas'] ?? []);

            $solicitud = SolicitudRegistro::create([
                'usuario_id' => $usuario->id,
                'rol_solicitado_id' => $rol->id,
                'estado' => 'pendiente',
                'enviada_en' => now(),
            ]);

            // Documentos anteriores (de una solicitud rechazada) se retiran sin borrarse.
            $perfil->documentos()->delete();
            $constancias = [];
            foreach ($documentos as $tipo => $archivos) {
                foreach (is_array($archivos) ? $archivos : [$archivos] as $archivo) {
                    $doc = $perfil->documentos()->create(
                        Archivos::guardar($archivo, "personal/{$perfil->id}/documentos", ['application/pdf'])
                        + ['tipo' => $tipo, 'solicitud_registro_id' => $solicitud->id, 'subido_por' => $usuario->id, 'estado_revision' => 'en_revision']
                    );
                    if ($tipo === 'constancia_curso') {
                        $constancias[] = $doc->id;
                    }
                }
            }

            $perfil->cursos()->delete();
            foreach (array_values($datos['cursos'] ?? []) as $i => $curso) {
                if (! empty($curso['nombre'])) {
                    $perfil->cursos()->create([
                        'nombre' => $curso['nombre'],
                        'institucion' => $curso['institucion'] ?? null,
                        'fecha_conclusion' => $curso['fecha_conclusion'] ?? null,
                        'documento_personal_id' => $constancias[$i] ?? null,
                    ]);
                }
            }

            Auditoria::registrar('solicitar_registro', 'personal', "Solicitud de registro como {$rol->nombre}: {$perfil->nombre} {$perfil->apellido_paterno}",
                $solicitud, null, ['correo' => $usuario->correo, 'rol' => $rol->clave], null, null, $usuario);
            Notificador::aCoordinadores('solicitud.nueva', 'Nueva solicitud de registro',
                "{$perfil->nombre} {$perfil->apellido_paterno} solicitó registrarse como {$rol->nombre}.", route('solicitudes.show', $solicitud), $solicitud);

            return $solicitud;
        });
    }

    private function exigirDocumentosDistintos(array $documentos): void
    {
        $huellas = [];

        foreach ($documentos as $tipo => $archivos) {
            foreach (is_array($archivos) ? $archivos : [$archivos] as $archivo) {
                if (! $archivo instanceof UploadedFile) {
                    throw ValidationException::withMessages([
                        "documentos.$tipo" => 'Adjunta un archivo PDF válido para este apartado.',
                    ]);
                }

                $huella = Archivos::huella($archivo);
                if (isset($huellas[$huella])) {
                    $anterior = config('clinica.documentos_requeridos')[$huellas[$huella]] ?? $huellas[$huella];
                    throw ValidationException::withMessages([
                        "documentos.$tipo" => "Este PDF ya se seleccionó en «{$anterior}». Adjunta un archivo distinto.",
                    ]);
                }

                $huellas[$huella] = $tipo;
            }
        }
    }

    /** Aprueba la solicitud, activa la cuenta y asigna los roles elegidos por el coordinador. */
    public function aprobar(SolicitudRegistro $solicitud, array $rolesIds, Usuario $coordinador, ?string $notas): void
    {
        $this->exigirPendiente($solicitud);
        if (empty($rolesIds)) {
            throw ValidationException::withMessages(['roles' => 'Selecciona al menos un rol para la cuenta.']);
        }

        DB::transaction(function () use ($solicitud, $rolesIds, $coordinador, $notas) {
            $solicitud->update(['estado' => 'aprobada', 'revisada_por' => $coordinador->id, 'revisada_en' => now(), 'notas_revision' => $notas]);
            $usuario = $solicitud->usuario;
            $usuario->forceFill(['estado' => 'activa', 'estado_cambiado_por' => $coordinador->id, 'estado_cambiado_en' => now(), 'motivo_estado' => null])->save();
            $usuario->roles()->syncWithPivotValues($rolesIds, ['asignado_por' => $coordinador->id, 'asignado_en' => now()]);
            // Los documentos entregados con la solicitud quedan aprobados junto con ella.
            DocumentoPersonal::where('solicitud_registro_id', $solicitud->id)->where('estado_revision', 'en_revision')
                ->update(['estado_revision' => 'aprobado', 'revisado_por' => $coordinador->id, 'revisado_en' => now()]);
            $roles = Rol::whereIn('id', $rolesIds)->pluck('nombre')->implode(', ');

            Auditoria::registrar('aprobar_solicitud', 'personal', "Solicitud aprobada: {$usuario->nombre_completo} ({$roles})", $solicitud,
                ['estado' => 'pendiente'], ['estado' => 'aprobada', 'roles' => $roles], $notas);
            Notificador::aCoordinadores('solicitud.aprobada', 'Solicitud aprobada',
                "{$coordinador->nombre_corto} aprobó la cuenta de {$usuario->nombre_completo} con rol: {$roles}.", route('personal.show', $usuario), $usuario);
            Notificador::enviar($usuario, 'cuenta.activada', 'Bienvenido(a) a la plataforma',
                "Tu cuenta fue aprobada. Roles asignados: {$roles}.", route('panel'), $usuario, excluirActor: false);
            $this->correo($usuario, 'Tu cuenta fue aprobada', "Tu solicitud de registro en la Clínica Psicopedagógica fue aprobada. Ya puedes iniciar sesión.\nRoles asignados: {$roles}.");
        });
    }

    public function rechazar(SolicitudRegistro $solicitud, string $motivo, Usuario $coordinador): void
    {
        $this->exigirPendiente($solicitud);

        DB::transaction(function () use ($solicitud, $motivo, $coordinador) {
            $solicitud->update(['estado' => 'rechazada', 'motivo_rechazo' => $motivo, 'revisada_por' => $coordinador->id, 'revisada_en' => now()]);
            $usuario = $solicitud->usuario;
            $usuario->forceFill(['estado' => 'rechazada', 'motivo_estado' => $motivo, 'estado_cambiado_por' => $coordinador->id, 'estado_cambiado_en' => now()])->save();
            DocumentoPersonal::where('solicitud_registro_id', $solicitud->id)->where('estado_revision', 'en_revision')
                ->update(['estado_revision' => 'rechazado', 'motivo_rechazo' => 'Solicitud de registro rechazada: '.$motivo, 'revisado_por' => $coordinador->id, 'revisado_en' => now()]);

            Auditoria::registrar('rechazar_solicitud', 'personal', "Solicitud rechazada: {$usuario->nombre_completo}", $solicitud,
                ['estado' => 'pendiente'], ['estado' => 'rechazada'], $motivo);
            Notificador::aCoordinadores('solicitud.rechazada', 'Solicitud rechazada',
                "{$coordinador->nombre_corto} rechazó la solicitud de {$usuario->nombre_completo}.", route('solicitudes.show', $solicitud), $solicitud);
            // El solicitante verá el motivo al intentar iniciar sesión; si hay SMTP configurado, también lo recibe por correo.
            $this->correo($usuario, 'Resultado de tu solicitud de registro', "Tu solicitud de registro en la Clínica Psicopedagógica no fue aprobada.\nMotivo: {$motivo}\n\nPuedes corregir la información y volver a enviar tu solicitud con el mismo correo.");
        });
    }

    /** Alta directa por el coordinador (la persona deberá cambiar su contraseña al primer acceso). */
    public function altaDirecta(array $datos, array $rolesIds, Usuario $coordinador): Usuario
    {
        return DB::transaction(function () use ($datos, $rolesIds, $coordinador) {
            $usuario = new Usuario(['correo' => $datos['correo']]);
            $usuario->contrasena = $datos['contrasena'];
            $usuario->estado = 'activa';
            $usuario->debe_cambiar_contrasena = true;
            $usuario->save();
            $usuario->perfil()->create(collect($datos)->only([
                'nombre', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'sexo', 'curp', 'telefono', 'direccion',
                'licenciatura', 'matricula', 'semestre', 'modalidad', 'tipo_perfil', 'antecedentes',
            ])->all());
            $usuario->perfil->areas()->sync($datos['areas'] ?? []);
            foreach ($datos['contactos'] ?? [] as $c) {
                if (! empty($c['nombre'])) {
                    $usuario->perfil->contactosEmergencia()->create(collect($c)->only(['nombre', 'apellido_paterno', 'apellido_materno', 'telefono', 'parentesco'])->all());
                }
            }
            $usuario->roles()->syncWithPivotValues($rolesIds, ['asignado_por' => $coordinador->id, 'asignado_en' => now()]);
            $roles = Rol::whereIn('id', $rolesIds)->pluck('nombre')->implode(', ');

            Auditoria::registrar('alta_directa', 'personal', "Alta directa de {$usuario->nombre_completo} ({$roles})", $usuario, null,
                ['correo' => $usuario->correo, 'roles' => $roles]);
            Notificador::aCoordinadores('personal.alta', 'Nuevo colaborador', "{$coordinador->nombre_corto} dio de alta a {$usuario->nombre_completo} ({$roles}).", route('personal.show', $usuario), $usuario);

            return $usuario;
        });
    }

    private function exigirPendiente(SolicitudRegistro $s): void
    {
        if ($s->estado !== 'pendiente') {
            throw ValidationException::withMessages(['solicitud' => 'Esta solicitud ya fue resuelta.']);
        }
    }

    private function correo(Usuario $usuario, string $asunto, string $texto): void
    {
        try {
            Mail::raw($texto, fn ($m) => $m->to($usuario->correo)->subject($asunto));
        } catch (\Throwable $e) {
            report($e); 
        }
    }
}