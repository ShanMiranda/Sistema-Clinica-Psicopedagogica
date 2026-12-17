<?php

namespace App\Services\Operaciones;

use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Rules\Curp;
use App\Services\Auditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/** Datos críticos del personal: correo de acceso, nombre, CURP y fecha de nacimiento. */
class EditarIdentidadPersonal implements OperacionCritica
{
    public const CAMPOS = ['correo', 'nombre', 'apellido_paterno', 'apellido_materno', 'curp', 'fecha_nacimiento'];

    public function etiqueta(): string
    {
        return 'Modificar datos críticos de un colaborador';
    }

    public function objetivo(array $carga): Model
    {
        return Usuario::findOrFail($carga['usuario_id']);
    }

    public function validarCarga(array $carga, Usuario $actor): void
    {
        abort_unless($actor->tienePermiso('personal.gestionar'), 403);
        $this->validarCampos($carga);
    }

    protected function validarCampos(array $carga): void
    {
        $u = $this->objetivo($carga);
        Validator::make($carga['campos'] ?? [], [
            'correo' => ['required', 'email', 'max:160', 'unique:usuarios,correo,'.$u->id],
            'nombre' => ['required', 'string', 'max:80'],
            'apellido_paterno' => ['required', 'string', 'max:80'],
            'apellido_materno' => ['nullable', 'string', 'max:80'],
            'curp' => ['nullable', new Curp($carga['campos']['fecha_nacimiento'] ?? null, $u->perfil?->sexo), 'unique:perfiles_personal,curp,'.$u->perfil?->id],
            'fecha_nacimiento' => ['nullable', 'date', 'before:today'],
        ])->validate();
    }

    public function valoresActuales(array $carga): array
    {
        $u = $this->objetivo($carga)->load('perfil');
        $actual = ['correo' => $u->correo] + ($u->perfil?->only(array_slice(self::CAMPOS, 1)) ?? []);

        return collect(self::CAMPOS)->mapWithKeys(fn ($c) => [$c => ($actual[$c] ?? null) instanceof \DateTimeInterface ? $actual[$c]->format('Y-m-d') : ($actual[$c] ?? null)])->all();
    }

    public function describir(array $carga): array
    {
        $u = $this->objetivo($carga)->load('perfil');
        $actual = ['correo' => $u->correo] + ($u->perfil?->only(array_slice(self::CAMPOS, 1)) ?? []);
        $filas = ['Colaborador' => $u->nombre_completo];
        foreach (self::CAMPOS as $c) {
            $antes = $actual[$c] instanceof \DateTimeInterface ? $actual[$c]->format('Y-m-d') : ($actual[$c] ?? '');
            if ((string) $antes !== (string) ($carga['campos'][$c] ?? '')) {
                $filas[ucfirst(str_replace('_', ' ', $c))] = ($antes ?: '—').' → '.(($carga['campos'][$c] ?? '') ?: '—');
            }
        }

        return $filas;
    }

    public function ejecutar(array $carga, Usuario $actor, SolicitudAutorizacion $autorizacion): mixed
    {
        return $this->aplicar($carga, $actor, $autorizacion);
    }

    public function ejecutarDirectamente(array $carga, Usuario $actor): Usuario
    {
        abort_unless($actor->esCoordinador() && (int) ($carga['usuario_id'] ?? 0) === $actor->id, 403);
        $this->validarCampos($carga);

        return $this->aplicar($carga, $actor, null);
    }

    private function aplicar(array $carga, Usuario $actor, ?SolicitudAutorizacion $autorizacion): Usuario
    {
        $u = $this->objetivo($carga);
        $campos = $carga['campos'];
        $u->correo = $campos['correo'];
        [$a1, $d1] = Auditoria::diferencias($u);
        $u->save();
        $perfil = $u->perfil;
        $perfil->fill(collect($campos)->except('correo')->all());
        [$a2, $d2] = Auditoria::diferencias($perfil);
        $perfil->save();
        Auditoria::registrar($autorizacion ? 'correccion_critica' : 'correccion_directa', 'personal',
            "Modificación de datos críticos de {$u->nombre_completo}", $u,
            $a1 + $a2, $d1 + $d2, $autorizacion?->justificacion ?? 'Actualización directa por el coordinador.',
            $autorizacion?->id, $actor);

        return $u;
    }
}