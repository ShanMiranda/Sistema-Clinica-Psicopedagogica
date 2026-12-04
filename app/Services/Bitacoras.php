<?php

namespace App\Services;

use App\Models\BitacoraClinica;
use App\Models\Cita;
use App\Models\EvidenciaBitacora;
use App\Models\Usuario;
use App\Models\VersionBitacora;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Núcleo clínico: registro de la bitácora de una intervención, evidencias y correcciones
 * versionadas. Ninguna versión anterior se sobrescribe en silencio.
 */
class Bitacoras
{
    public function __construct(private Agenda $agenda) {}

    /**
     * Guarda la bitácora como borrador o la registra (cierra). Al registrarla, la cita pasa a "completada".
     *
     * @param  UploadedFile[]  $evidencias
     */
    public function guardar(Cita $cita, array $campos, array $evidencias, Usuario $actor, bool $registrar, bool $confirmarAsistencia = false): BitacoraClinica
    {
        if (in_array($cita->estado, ['cancelada', 'reagendada', 'inasistencia'], true)) {
            throw ValidationException::withMessages(['cita' => 'No se puede registrar bitácora de una cita '.Cita::ESTADOS[$cita->estado].'.']);
        }
        if ($cita->inicia_en->isFuture()) {
            throw ValidationException::withMessages(['cita' => 'La bitácora se llena después de realizar la intervención.']);
        }
        $existente = $cita->bitacora;
        if ($existente?->estaRegistrada()) {
            throw ValidationException::withMessages(['cita' => 'La bitácora ya fue registrada. Para cambiarla utiliza «Corregir».']);
        }
        $this->validarCupoEvidencias($existente, count($evidencias));

        return DB::transaction(function () use ($cita, $campos, $evidencias, $actor, $registrar, $confirmarAsistencia, $existente) {
            if ($registrar && ! $cita->asistencia?->asistio) {
                if (! $confirmarAsistencia) {
                    throw ValidationException::withMessages(['confirmar_asistencia' => 'La asistencia del paciente no se ha registrado. Confírmala para cerrar la sesión.']);
                }
                $this->agenda->registrarAsistencia($cita, true, $actor, 'Confirmada por el terapeuta responsable al registrar la bitácora');
                $cita->refresh();
            }

            $bitacora = $existente ?? new BitacoraClinica(['cita_id' => $cita->id, 'paciente_id' => $cita->paciente_id]);
            $bitacora->fill(array_intersect_key($campos, array_flip(BitacoraClinica::CAMPOS_CLINICOS)));
            $bitacora->autor_id = $actor->id;
            if ($registrar) {
                $bitacora->estado = 'registrada';
                $bitacora->registrada_en = now();
            }
            $bitacora->save();
            $this->guardarEvidencias($bitacora, $evidencias, $actor);

            if ($registrar) {
                $this->agenda->completar($cita, $actor);
            }
            Auditoria::registrar($registrar ? 'registrar' : 'guardar_borrador', 'bitacora',
                ($registrar ? 'Registro' : 'Borrador')." de bitácora de la cita #{$cita->id}", $bitacora,
                null, ['estado' => $bitacora->estado, 'evidencias_nuevas' => count($evidencias)]);

            return $bitacora;
        });
    }

    /**
     * Corrige una bitácora registrada: guarda la versión anterior íntegra con justificación.
     * El contenido clínico no se copia a la auditoría, solo los nombres de los campos modificados.
     */
    public function corregir(BitacoraClinica $bitacora, array $campos, Usuario $actor, string $justificacion, ?int $autorizacionId = null): BitacoraClinica
    {
        if (! $bitacora->estaRegistrada()) {
            throw ValidationException::withMessages(['bitacora' => 'La bitácora es un borrador y puede editarse directamente.']);
        }
        if (! $autorizacionId && ! $bitacora->dentroDePlazoCorreccion()) {
            throw ValidationException::withMessages(['bitacora' => 'El plazo de corrección terminó. Se requiere autorización del coordinador.']);
        }

        return DB::transaction(function () use ($bitacora, $campos, $actor, $justificacion, $autorizacionId) {
            $bitacora = BitacoraClinica::lockForUpdate()->find($bitacora->id);
            $nuevos = array_intersect_key($campos, array_flip(BitacoraClinica::CAMPOS_CLINICOS));
            $normalizar = fn ($k, $v) => str_starts_with($k, 'hora_') ? substr((string) $v, 0, 5) : trim((string) $v);
            $cambiados = collect($nuevos)->filter(fn ($v, $k) => $normalizar($k, $v) !== $normalizar($k, $bitacora->{$k}))->keys();
            if ($cambiados->isEmpty()) {
                throw ValidationException::withMessages(['bitacora' => 'No hay cambios que guardar.']);
            }

            VersionBitacora::create([
                'bitacora_clinica_id' => $bitacora->id,
                'version' => $bitacora->version,
                'objetivo' => $bitacora->objetivo,
                'descripcion_actividad' => $bitacora->descripcion_actividad,
                'observaciones' => $bitacora->observaciones,
                'hora_inicio' => $bitacora->hora_inicio,
                'hora_termino' => $bitacora->hora_termino,
                'editada_por' => $actor->id,
                'justificacion' => $justificacion,
                'solicitud_autorizacion_id' => $autorizacionId,
            ]);
            $bitacora->fill($nuevos);
            $bitacora->version++;
            $bitacora->save();

            Auditoria::registrar('corregir', 'bitacora', "Corrección de bitácora de la cita #{$bitacora->cita_id} (versión {$bitacora->version})",
                $bitacora, ['version' => $bitacora->version - 1], ['version' => $bitacora->version, 'campos_modificados' => $cambiados->values()->all()],
                $justificacion, $autorizacionId, $actor);

            return $bitacora;
        });
    }

    /** @param UploadedFile[] $evidencias */
    public function agregarEvidencias(BitacoraClinica $bitacora, array $evidencias, Usuario $actor): void
    {
        $this->validarCupoEvidencias($bitacora, count($evidencias));
        DB::transaction(function () use ($bitacora, $evidencias, $actor) {
            $this->guardarEvidencias($bitacora, $evidencias, $actor);
            Auditoria::registrar('agregar_evidencia', 'bitacora', 'Evidencia agregada a la bitácora de la cita #'.$bitacora->cita_id, $bitacora, null, ['cantidad' => count($evidencias)]);
        });
    }

    public function eliminarEvidencia(EvidenciaBitacora $evidencia, Usuario $actor): void
    {
        $evidencia->forceFill(['eliminada_por' => $actor->id])->save();
        $evidencia->delete();
        Auditoria::registrar('eliminar_evidencia', 'bitacora', "Evidencia retirada de la bitácora de la cita #{$evidencia->bitacora->cita_id} (el archivo se conserva)", $evidencia->bitacora);
    }

    private function validarCupoEvidencias(?BitacoraClinica $bitacora, int $nuevas): void
    {
        $max = config('clinica.limites.evidencias_por_bitacora');
        $actuales = $bitacora?->evidencias()->count() ?? 0;
        if ($actuales + $nuevas > $max) {
            throw ValidationException::withMessages(['evidencias' => "Cada bitácora admite como máximo {$max} imágenes de evidencia."]);
        }
    }

    /** @param UploadedFile[] $evidencias */
    private function guardarEvidencias(BitacoraClinica $bitacora, array $evidencias, Usuario $actor): void
    {
        foreach ($evidencias as $archivo) {
            $datos = Archivos::guardar($archivo, "evidencias/{$bitacora->paciente_id}", ['image/jpeg', 'image/png']);
            $bitacora->evidencias()->create($datos + ['subida_por' => $actor->id]);
        }
    }
}