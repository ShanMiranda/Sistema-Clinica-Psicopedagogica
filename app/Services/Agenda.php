<?php

namespace App\Services;

use App\Models\AsignacionPaciente;
use App\Models\AsistenciaCita;
use App\Models\Cita;
use App\Models\HistorialEstadoCita;
use App\Models\Paciente;
use App\Models\ParticipanteCita;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reglas de negocio de la agenda: disponibilidad, agendamiento, reagendamiento,
 * asistencia, cancelación y cierre. La base de datos respalda la regla de "sin empalmes"
 * con restricciones de exclusión, así que dos personas agendando a la vez no generan conflicto.
 */
class Agenda
{
    /**
     * Especialistas que pueden ser responsables o co-terapeutas: cuentas activas con rol clínico
     * o con un rol que puede ser responsable de citas (p. ej. el Coordinador que atiende casos).
     */
    public function especialistas(): Collection
    {
        return Usuario::activos()
            ->whereHas('roles', fn ($r) => $r->where(fn ($w) => $w->where('es_clinico', true)->orWhereIn('clave', config('clinica.roles_responsables'))))
            ->with(['perfil', 'roles'])
            ->get()
            ->sortBy(fn ($u) => $u->nombre_completo)
            ->values();
    }

    /** Devuelve, por usuario ocupado, las citas que se empalman con el intervalo. */
    public function ocupados(Carbon $inicio, Carbon $fin, ?int $excluirCitaId = null): Collection
    {
        return ParticipanteCita::query()
            ->where('activo', true)
            ->whereRaw('rango_tiempo && tstzrange(?, ?, \'[)\')', [$inicio->toIso8601String(), $fin->toIso8601String()])
            ->when($excluirCitaId, fn ($q) => $q->where('cita_id', '<>', $excluirCitaId))
            ->with('cita:id,inicia_en,termina_en,estado')
            ->get()
            ->groupBy('usuario_id');
    }

    public function validarHorario(Carbon $inicio, Carbon $fin, bool $exigirFuturo = true): void
    {
        $errores = [];
        if ($fin->lessThanOrEqualTo($inicio)) {
            $errores['hora_fin'] = 'La hora de término debe ser posterior a la hora de inicio.';
        } elseif (! $inicio->isSameDay($fin)) {
            $errores['hora_fin'] = 'La cita debe iniciar y terminar el mismo día.';
        } elseif ($inicio->diffInMinutes($fin) < 15) {
            $errores['hora_fin'] = 'La cita debe durar al menos 15 minutos.';
        } elseif ($inicio->diffInMinutes($fin) > 240) {
            $errores['hora_fin'] = 'La cita no puede durar más de 4 horas.';
        }
        if ($exigirFuturo && $inicio->isPast()) {
            $errores['fecha'] = 'No es posible agendar citas en un horario que ya pasó.';
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    /** Verifica responsable / co-terapeuta: existen, están activos, tienen el rol adecuado y están libres. */
    public function validarParticipantes(int $responsableId, ?int $coterapeutaId, Carbon $inicio, Carbon $fin, ?int $excluirCitaId = null): void
    {
        $errores = [];
        $responsable = Usuario::activos()->find($responsableId);
        if (! $responsable || ! $responsable->puedeSerResponsable()) {
            $errores['responsable_id'] = 'El responsable debe ser un Titular, Terapeuta o Coordinador con cuenta activa.';
        }
        if ($coterapeutaId) {
            $co = Usuario::activos()->find($coterapeutaId);
            if (! $co || ! $co->tienePracticaClinica()) {
                $errores['coterapeuta_id'] = 'El co-terapeuta debe ser un especialista con cuenta activa.';
            } elseif ($coterapeutaId === $responsableId) {
                $errores['coterapeuta_id'] = 'El co-terapeuta no puede ser la misma persona que el responsable.';
            }
        }

        if (! $errores) {
            $ocupados = $this->ocupados($inicio, $fin, $excluirCitaId);
            if ($ocupados->has($responsableId)) {
                $errores['responsable_id'] = 'El terapeuta responsable ya tiene una cita en ese horario.';
            }
            if ($coterapeutaId && $ocupados->has($coterapeutaId)) {
                $errores['coterapeuta_id'] = 'El co-terapeuta ya tiene una cita en ese horario.';
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }
    }

    public function validarPaciente(Paciente $paciente, Carbon $inicio, Carbon $fin, ?int $excluirCitaId = null): void
    {
        if ($paciente->estado_expediente !== 'activo') {
            throw ValidationException::withMessages(['paciente_id' => 'El expediente del paciente no está activo.']);
        }
        $empalme = Cita::activas()->where('paciente_id', $paciente->id)->enRango($inicio, $fin)
            ->when($excluirCitaId, fn ($q) => $q->where('id', '<>', $excluirCitaId))->exists();
        if ($empalme) {
            throw ValidationException::withMessages(['paciente_id' => 'El paciente ya tiene una cita en ese horario.']);
        }
    }

    /**
     * @param  array{paciente_id:int, area_clinica_id:int, inicia_en:Carbon, termina_en:Carbon, responsable_id:int, coterapeuta_id:?int, requiere_coterapeuta:bool, observaciones_administrativas:?string}  $d
     */
    public function agendar(array $d, Usuario $actor, ?int $reagendadaDe = null, bool $permitirPasado = false): Cita
    {
        $paciente = Paciente::findOrFail($d['paciente_id']);
        // $permitirPasado solo se usa para cargar historial (seeder de demostración / importaciones), nunca desde la interfaz.
        $this->validarHorario($d['inicia_en'], $d['termina_en'], exigirFuturo: ! $permitirPasado);
        $this->validarPaciente($paciente, $d['inicia_en'], $d['termina_en']);
        $this->validarParticipantes($d['responsable_id'], $d['coterapeuta_id'] ?? null, $d['inicia_en'], $d['termina_en']);
        if (! empty($d['requiere_coterapeuta']) && empty($d['coterapeuta_id'])) {
            throw ValidationException::withMessages(['coterapeuta_id' => 'Indicaste que la cita requiere co-terapeuta: selecciona uno.']);
        }

        return $this->protegerEmpalmes(function () use ($d, $actor, $paciente, $reagendadaDe) {
            $cita = Cita::create([
                'paciente_id' => $paciente->id,
                'area_clinica_id' => $d['area_clinica_id'],
                'inicia_en' => $d['inicia_en'],
                'termina_en' => $d['termina_en'],
                'estado' => 'programada',
                'requiere_coterapeuta' => (bool) ($d['requiere_coterapeuta'] ?? false),
                'observaciones_administrativas' => $d['observaciones_administrativas'] ?? null,
                'agendada_por' => $actor->id,
                'reagendada_de_id' => $reagendadaDe,
            ]);
            $this->sincronizarParticipantes($cita, $d['responsable_id'], $d['coterapeuta_id'] ?? null);
            $this->registrarEstado($cita, null, 'programada', $actor, $reagendadaDe ? 'Cita creada por reagendamiento' : null);
            $this->asegurarAsignacion($paciente->id, $d['responsable_id'], $actor);

            $cita->load('paciente', 'participantes');
            Auditoria::registrar($reagendadaDe ? 'reagendar' : 'crear', 'citas',
                "Cita #{$cita->id} para {$paciente->nombre_completo} el {$cita->inicia_en->format('d/m/Y H:i')}", $cita,
                null, $this->resumen($cita));

            $fecha = $cita->inicia_en->translatedFormat('l j \d\e F, H:i');
            Notificador::enviar($d['responsable_id'], 'cita.asignada', 'Nueva cita asignada',
                "Tienes una cita con {$paciente->nombre_completo} el {$fecha} como responsable.", route('citas.show', $cita), $cita);
            if (! empty($d['coterapeuta_id'])) {
                Notificador::enviar($d['coterapeuta_id'], 'cita.asignada', 'Participación como co-terapeuta',
                    "Participarás como co-terapeuta con {$paciente->nombre_completo} el {$fecha}.", route('citas.show', $cita), $cita);
            }

            return $cita;
        });
    }

    /** Reagenda: la cita original queda como "reagendada" (conserva su historia) y se crea una nueva ligada. */
    public function reagendar(Cita $original, array $d, Usuario $actor, ?string $motivo): Cita
    {
        if ($original->estado !== 'programada') {
            throw ValidationException::withMessages(['cita' => 'Solo se pueden reagendar citas programadas.']);
        }

        return DB::transaction(function () use ($original, $d, $actor, $motivo) {
            $original->update(['estado' => 'reagendada']);
            $this->registrarEstado($original, 'programada', 'reagendada', $actor, $motivo);
            $d['paciente_id'] = $original->paciente_id;
            $nueva = $this->agendar($d, $actor, $original->id);

            Notificador::aCoordinadores('cita.reagendada', 'Cita reagendada',
                "La cita #{$original->id} de {$original->paciente->nombre_completo} se reagendó para el {$nueva->inicia_en->format('d/m/Y H:i')}.",
                route('citas.show', $nueva), $nueva);
            $anteriores = $original->participantes->pluck('usuario_id')->diff($nueva->participantes->pluck('usuario_id'));
            Notificador::enviar($anteriores, 'cita.reagendada', 'Cita reagendada',
                "La cita de {$original->paciente->nombre_completo} del {$original->inicia_en->format('d/m/Y H:i')} se reagendó y ya no la tienes asignada.",
                route('citas.show', $nueva), $nueva);

            return $nueva;
        });
    }

    /** Cambios operativos de una cita programada futura (especialistas, área, observaciones). */
    public function actualizar(Cita $cita, array $d, Usuario $actor): Cita
    {
        if ($cita->estado !== 'programada' || $cita->estaProtegida()) {
            throw ValidationException::withMessages(['cita' => 'Esta cita ya no admite cambios directos. Si es necesario, solicita una corrección autorizada.']);
        }
        $this->validarParticipantes($d['responsable_id'], $d['coterapeuta_id'] ?? null, $cita->inicia_en, $cita->termina_en, $cita->id);
        if (! empty($d['requiere_coterapeuta']) && empty($d['coterapeuta_id'])) {
            throw ValidationException::withMessages(['coterapeuta_id' => 'Indicaste que la cita requiere co-terapeuta: selecciona uno.']);
        }

        return $this->protegerEmpalmes(function () use ($cita, $d, $actor) {
            $antes = $this->resumen($cita);
            $cita->fill([
                'area_clinica_id' => $d['area_clinica_id'],
                'requiere_coterapeuta' => (bool) ($d['requiere_coterapeuta'] ?? false),
                'observaciones_administrativas' => $d['observaciones_administrativas'] ?? null,
            ])->save();
            $previos = $cita->participantes->pluck('usuario_id');
            $this->sincronizarParticipantes($cita, $d['responsable_id'], $d['coterapeuta_id'] ?? null);
            $this->asegurarAsignacion($cita->paciente_id, $d['responsable_id'], $actor);
            $cita->load('participantes');

            Auditoria::registrar('actualizar', 'citas', "Modificación de la cita #{$cita->id}", $cita, $antes, $this->resumen($cita));
            $nuevos = $cita->participantes->pluck('usuario_id')->diff($previos);
            Notificador::enviar($nuevos, 'cita.asignada', 'Nueva cita asignada',
                "Se te asignó la cita de {$cita->paciente->nombre_completo} del {$cita->inicia_en->format('d/m/Y H:i')}.", route('citas.show', $cita), $cita);
            Notificador::enviar($previos->diff($cita->participantes->pluck('usuario_id')), 'cita.retirada', 'Cita reasignada',
                "La cita de {$cita->paciente->nombre_completo} del {$cita->inicia_en->format('d/m/Y H:i')} fue asignada a otro especialista.", null, $cita);
            if ($previos->sort()->values()->all() !== $cita->participantes->pluck('usuario_id')->sort()->values()->all()) {
                Notificador::aCoordinadores('cita.cambio_terapeuta', 'Cambio de especialista en una cita',
                    "Se modificaron los especialistas de la cita #{$cita->id} ({$cita->paciente->nombre_completo}).", route('citas.show', $cita), $cita);
            }

            return $cita;
        });
    }

    /**
     * Corrección de una cita protegida (RN08). Solo se invoca desde la operación crítica autorizada.
     */
    public function corregirProtegida(Cita $cita, Carbon $inicio, Carbon $fin, int $responsableId, ?int $coterapeutaId, Usuario $actor, int $autorizacionId, string $justificacion): Cita
    {
        $this->validarHorario($inicio, $fin, exigirFuturo: false);
        $this->validarParticipantes($responsableId, $coterapeutaId, $inicio, $fin, $cita->id);

        return $this->protegerEmpalmes(function () use ($cita, $inicio, $fin, $responsableId, $coterapeutaId, $actor, $autorizacionId, $justificacion) {
            $antes = $this->resumen($cita);
            $cita->update(['inicia_en' => $inicio, 'termina_en' => $fin]);
            $this->sincronizarParticipantes($cita, $responsableId, $coterapeutaId);
            $cita->load('participantes');
            Auditoria::registrar('correccion_critica', 'citas', "Corrección autorizada de la cita #{$cita->id}", $cita,
                $antes, $this->resumen($cita), $justificacion, $autorizacionId, $actor);
            Notificador::aCoordinadores('cita.correccion', 'Corrección crítica de una cita',
                "Se corrigió la cita #{$cita->id} ({$cita->paciente->nombre_completo}) con autorización.", route('citas.show', $cita), $cita);

            return $cita;
        });
    }

    public function registrarAsistencia(Cita $cita, bool $asistio, Usuario $actor, ?string $notas = null): Cita
    {
        if (! in_array($cita->estado, ['programada', 'en_curso', 'inasistencia'], true)) {
            throw ValidationException::withMessages(['asistencia' => 'No es posible registrar asistencia en una cita '.Cita::ESTADOS[$cita->estado].'.']);
        }
        // Reglas de horario (decisión 3-A): «Asistió» desde el inicio; «No asistió» desde el inicio + 15 min.
        // Después del horario se puede registrar sin límite; queda auditado como cualquier otro registro.
        if ($asistio && $cita->inicia_en->isFuture()) {
            throw ValidationException::withMessages(['asistencia' => 'La asistencia se registra a partir de la hora de inicio de la cita ('.$cita->inicia_en->format('H:i').').']);
        }
        if (! $asistio && $cita->inicia_en->copy()->addMinutes(Cita::TOLERANCIA_INASISTENCIA_MINUTOS)->isFuture()) {
            throw ValidationException::withMessages(['asistencia' => 'La inasistencia se registra después de '.Cita::TOLERANCIA_INASISTENCIA_MINUTOS.' minutos de tolerancia (a partir de las '
                .$cita->inicia_en->copy()->addMinutes(Cita::TOLERANCIA_INASISTENCIA_MINUTOS)->format('H:i').').']);
        }
        if (! $asistio && $cita->bitacora()->where('estado', 'registrada')->exists()) {
            throw ValidationException::withMessages(['asistencia' => 'La cita ya tiene bitácora registrada; no puede marcarse como inasistencia.']);
        }

        return DB::transaction(function () use ($cita, $asistio, $actor, $notas) {
            $anterior = $cita->estado;
            AsistenciaCita::updateOrCreate(['cita_id' => $cita->id], [
                'asistio' => $asistio, 'registrada_por' => $actor->id, 'registrada_en' => now(), 'notas' => $notas,
            ]);
            $nuevo = $asistio ? 'en_curso' : 'inasistencia';
            if ($anterior !== $nuevo) {
                $cita->update(['estado' => $nuevo]);
                $this->registrarEstado($cita, $anterior, $nuevo, $actor, $asistio ? 'Asistencia confirmada' : 'Inasistencia registrada');
            }
            $tardio = $cita->termina_en->isPast();
            Auditoria::registrar('asistencia', 'citas', ($asistio ? 'Asistencia' : 'Inasistencia')." registrada en la cita #{$cita->id}".($tardio ? ' (después del horario de la cita)' : ''),
                $cita, ['estado' => $anterior], ['estado' => $nuevo, 'asistio' => $asistio, 'registro_tardio' => $tardio]);
            if ($asistio && ! $tardio && $cita->idResponsable() !== $actor->id) {
                Notificador::enviar($cita->idResponsable(), 'cita.asistencia', 'Paciente en clínica',
                    "{$cita->paciente->nombre_completo} llegó a su cita de las {$cita->inicia_en->format('H:i')}.", route('citas.show', $cita), $cita);
            }

            return $cita->refresh();
        });
    }

    public function cancelar(Cita $cita, string $motivo, Usuario $actor): Cita
    {
        if ($cita->estado !== 'programada') {
            throw ValidationException::withMessages(['cita' => 'Solo se pueden cancelar citas programadas.']);
        }

        return DB::transaction(function () use ($cita, $motivo, $actor) {
            $cita->update(['estado' => 'cancelada', 'motivo_cancelacion' => $motivo, 'cancelada_por' => $actor->id, 'cancelada_en' => now()]);
            $this->registrarEstado($cita, 'programada', 'cancelada', $actor, $motivo);
            Auditoria::registrar('cancelar', 'citas', "Cancelación de la cita #{$cita->id}", $cita, ['estado' => 'programada'], ['estado' => 'cancelada'], $motivo);
            Notificador::enviar($cita->participantes->pluck('usuario_id'), 'cita.cancelada', 'Cita cancelada',
                "Se canceló la cita de {$cita->paciente->nombre_completo} del {$cita->inicia_en->format('d/m/Y H:i')}. Motivo: {$motivo}", route('citas.show', $cita), $cita);

            return $cita;
        });
    }

    /** Cierra la cita cuando ya tiene asistencia y bitácora registrada (el trigger de BD lo vuelve a exigir). */
    public function completar(Cita $cita, Usuario $actor): void
    {
        if ($cita->estado === 'completada') {
            return;
        }
        $anterior = $cita->estado;
        $cita->update(['estado' => 'completada', 'completada_en' => now()]);
        $this->registrarEstado($cita, $anterior, 'completada', $actor, 'Bitácora registrada');
    }

    // ------------------------------------------------------------------ Internos

    private function sincronizarParticipantes(Cita $cita, int $responsableId, ?int $coterapeutaId): void
    {
        // Se eliminan primero para no chocar con los índices únicos al intercambiar papeles.
        $cita->participantes()->delete();
        $cita->participantes()->create(['usuario_id' => $responsableId, 'papel' => 'responsable']);
        if ($coterapeutaId) {
            $cita->participantes()->create(['usuario_id' => $coterapeutaId, 'papel' => 'co_terapeuta']);
        }
        $cita->unsetRelation('participantes');
    }

    private function asegurarAsignacion(int $pacienteId, int $usuarioId, Usuario $actor): void
    {
        AsignacionPaciente::firstOrCreate(
            ['paciente_id' => $pacienteId, 'usuario_id' => $usuarioId, 'estado' => 'activa'],
            ['origen' => 'cita', 'asignado_por' => $actor->id, 'asignado_en' => now()],
        );
    }

    public function registrarEstado(Cita $cita, ?string $de, string $a, Usuario $actor, ?string $motivo = null): void
    {
        HistorialEstadoCita::create([
            'cita_id' => $cita->id, 'estado_anterior' => $de, 'estado_nuevo' => $a,
            'cambiado_por' => $actor->id, 'motivo' => $motivo, 'cambiado_en' => now(),
        ]);
    }

    public function resumen(Cita $cita): array
    {
        $cita->loadMissing('participantes');

        return [
            'paciente_id' => $cita->paciente_id,
            'area_clinica_id' => $cita->area_clinica_id,
            'inicia_en' => $cita->inicia_en?->format('Y-m-d H:i'),
            'termina_en' => $cita->termina_en?->format('Y-m-d H:i'),
            'estado' => $cita->estado,
            'responsable_id' => $cita->idResponsable(),
            'coterapeuta_id' => $cita->idCoterapeuta(),
            'requiere_coterapeuta' => $cita->requiere_coterapeuta,
        ];
    }

    /** Traduce la violación de la restricción de exclusión (SQLSTATE 23P01) a un error comprensible. */
    private function protegerEmpalmes(callable $operacion)
    {
        try {
            return DB::transaction($operacion);
        } catch (QueryException $e) {
            if ($e->getCode() === '23P01') {
                $campo = str_contains($e->getMessage(), 'citas_paciente_sin_empalme') ? 'paciente_id' : 'responsable_id';
                throw ValidationException::withMessages([
                    $campo => 'Otro usuario acaba de ocupar ese horario. Actualiza la disponibilidad y elige otro.',
                ]);
            }
            throw $e;
        }
    }
}