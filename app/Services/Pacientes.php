<?php

namespace App\Services;

use App\Models\AsignacionPaciente;
use App\Models\Paciente;
use App\Models\Tutor;
use App\Models\Usuario;
use App\Support\Curp;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Pacientes
{
    
    public function posiblesDuplicados(array $d, ?int $excluirId = null): Collection
    {
        $nombre = mb_strtolower(trim(($d['nombre'] ?? '').' '.($d['apellido_paterno'] ?? '').' '.($d['apellido_materno'] ?? '')));
        $fecha = ! empty($d['fecha_nacimiento']) ? Carbon::parse($d['fecha_nacimiento'])->toDateString() : null;

        return Paciente::withTrashed()
            ->when($excluirId, fn ($q) => $q->where('id', '<>', $excluirId))
            ->where(function ($q) use ($d, $nombre, $fecha) {
                $q->whereRaw('false');
                if (! empty($d['curp'])) {
                    $q->orWhere('curp', Curp::normalizar($d['curp']));
                }
                if ($fecha) {
                    $q->orWhere(fn ($w) => $w->whereDate('fecha_nacimiento', $fecha)
                        ->whereRaw("similarity(lower(nombre || ' ' || apellido_paterno || ' ' || coalesce(apellido_materno, '')), ?) > 0.45", [$nombre]));
                }
                if (mb_strlen($nombre) > 8) {
                    $q->orWhereRaw("similarity(lower(nombre || ' ' || apellido_paterno || ' ' || coalesce(apellido_materno, '')), ?) > 0.8", [$nombre]);
                }
            })
            ->limit(5)
            ->get(['id', 'folio', 'nombre', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'curp', 'estado_expediente', 'deleted_at']);
    }

    public function crear(array $datos, array $tutores, Usuario $actor, bool $duplicadoConfirmado): Paciente
    {
        $this->validarAutoregistro($datos, $actor);
        $duplicados = $this->posiblesDuplicados($datos);
        if ($duplicados->firstWhere('curp', $datos['curp'] ?? '__') || ($duplicados->isNotEmpty() && ! $duplicadoConfirmado)) {
            throw ValidationException::withMessages([
                'duplicado' => 'Se encontraron expedientes posiblemente duplicados: '.$duplicados->map(fn ($p) => "{$p->folio} {$p->nombre_completo} ({$p->fecha_nacimiento->format('d/m/Y')})")->implode('; ')
                    .'. Verifica que no se trate del mismo paciente; si es distinto, marca la casilla de confirmación.',
            ]);
        }
        $this->validarTutores($tutores, Carbon::parse($datos['fecha_nacimiento']));

        return DB::transaction(function () use ($datos, $tutores, $actor) {
            $paciente = new Paciente($datos);
            $paciente->folio = Folios::siguientePaciente();
            $paciente->registrado_por = $actor->id;
            $paciente->save();

            $this->guardarTutores($paciente, $tutores, actor: $actor);

            // Un especialista clínico que registra a un paciente queda asignado a él.
            // El Coordinador registra pacientes de forma administrativa: no se autoasigna.
            if ($actor->tieneRolClinico() && $actor->puedeSerResponsable()) {
                AsignacionPaciente::create(['paciente_id' => $paciente->id, 'usuario_id' => $actor->id, 'origen' => 'registro', 'asignado_por' => $actor->id, 'asignado_en' => now()]);
            }

            Auditoria::registrar('crear', 'pacientes', "Registro del paciente {$paciente->folio} {$paciente->nombre_completo}", $paciente, null,
                $paciente->only(['folio', 'nombre', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'area_clinica_id']) + ['tutores' => count($tutores)]);
            Notificador::aCoordinadores('paciente.nuevo', 'Nuevo paciente registrado',
                "{$actor->nombre_corto} registró a {$paciente->nombre_completo} ({$paciente->folio}).", route('pacientes.show', $paciente), $paciente);

            return $paciente;
        });
    }

    private function validarAutoregistro(array $datos, Usuario $actor): void
    {
        $perfil = $actor->tieneRolClinico() ? $actor->perfil : null;
        if (! $perfil || empty($datos['fecha_nacimiento'])) {
            return;
        }

        $curpPersonal = Curp::normalizar($perfil->curp);
        $curpPaciente = Curp::normalizar($datos['curp'] ?? null);
        $coincideCurp = $curpPersonal && $curpPaciente && $curpPersonal === $curpPaciente;
        $curpsDistintas = $curpPersonal && $curpPaciente && $curpPersonal !== $curpPaciente;
        $coincideNombreFecha = ! $curpsDistintas
            && $perfil->fecha_nacimiento?->toDateString() === Carbon::parse($datos['fecha_nacimiento'])->toDateString()
            && $this->normalizarNombre($perfil->nombre.' '.$perfil->apellido_paterno.' '.$perfil->apellido_materno)
                === $this->normalizarNombre(($datos['nombre'] ?? '').' '.($datos['apellido_paterno'] ?? '').' '.($datos['apellido_materno'] ?? ''));

        if ($coincideCurp || $coincideNombreFecha) {
            throw ValidationException::withMessages([
                'nombre' => 'No puedes registrar un expediente de paciente con tus propios datos.',
            ]);
        }
    }

    private function normalizarNombre(string $nombre): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($nombre)) ?? '');
    }

    /** Datos generales no críticos (los de identidad requieren autorización). */
    public function actualizarGenerales(Paciente $paciente, array $datos): Paciente
    {
        $paciente->fill(collect($datos)->except(Paciente::CAMPOS_IDENTIDAD)->all());
        [$antes, $despues] = Auditoria::diferencias($paciente);
        if ($despues) {
            $paciente->save();
            Auditoria::registrar('actualizar', 'pacientes', "Actualización de datos generales de {$paciente->folio}", $paciente, $antes, $despues);
        }

        return $paciente;
    }

    public function agregarTutor(Paciente $paciente, array $t, ?Usuario $actor = null): void
    {
        DB::transaction(function () use ($paciente, $t, $actor) {
            $this->guardarTutores($paciente, [$t], conservarPrincipal: empty($t['es_principal']), actor: $actor);
            Auditoria::registrar('agregar_tutor', 'pacientes', "Tutor agregado al expediente {$paciente->folio}: {$t['nombre']} {$t['apellido_paterno']}", $paciente);
        });
    }

    
    public function vincularTutor(Paciente $paciente, array $d, Usuario $actor): void
    {
        $tutor = Tutor::visiblesPara($actor)->find($d['tutor_id']);
        if (! $tutor) {
            throw ValidationException::withMessages(['tutor_id' => 'El tutor elegido no existe o no está disponible para ti.']);
        }
        if ($paciente->tutores()->whereKey($tutor->id)->exists()) {
            throw ValidationException::withMessages(['tutor_id' => 'Ese tutor ya está vinculado a este expediente.']);
        }
        if ($paciente->tutores()->count() >= 4) {
            throw ValidationException::withMessages(['tutor_id' => 'Un expediente admite como máximo 4 tutores.']);
        }
        DB::transaction(function () use ($paciente, $tutor, $d) {
            if (! empty($d['es_principal'])) {
                $paciente->tutores()->newPivotStatement()->where('paciente_id', $paciente->id)->update(['es_principal' => false]);
            }
            $paciente->tutores()->attach($tutor->id, [
                'parentesco' => $d['parentesco'],
                'es_principal' => ! empty($d['es_principal']),
                'es_contacto_emergencia' => ! empty($d['es_contacto_emergencia']),
            ]);
            $this->asegurarPrincipal($paciente);
            Auditoria::registrar('vincular_tutor', 'pacientes', "Tutor existente {$tutor->nombre_completo} vinculado al expediente {$paciente->folio}", $paciente,
                null, ['tutor_id' => $tutor->id, 'parentesco' => $d['parentesco']]);
        });
    }

    public function actualizarTutor(Paciente $paciente, Tutor $tutor, array $t): void
    {
        
        $expedientes = $tutor->pacientes()->count();
        DB::transaction(function () use ($paciente, $tutor, $t, $expedientes) {
            $tutor->fill(collect($t)->only(['nombre', 'apellido_paterno', 'apellido_materno', 'telefono_celular', 'telefono_casa', 'correo', 'direccion', 'contacto_adicional'])->all());
            if ($tutor->isDirty() && $expedientes > 1 && empty($t['confirmar_compartido'])) {
                throw ValidationException::withMessages(['confirmar_compartido' => "Este tutor está vinculado a {$expedientes} expedientes: confirma que el cambio de sus datos aplica para todos."]);
            }
            [$antes, $despues] = Auditoria::diferencias($tutor);
            if ($despues && $expedientes > 1) {
                $despues['expedientes_afectados'] = $expedientes;
            }
            $tutor->save();
            if (! empty($t['es_principal'])) {
                $paciente->tutores()->newPivotStatement()->where('paciente_id', $paciente->id)->update(['es_principal' => false]);
            }
            $paciente->tutores()->updateExistingPivot($tutor->id, [
                'parentesco' => $t['parentesco'],
                'es_principal' => ! empty($t['es_principal']) || $paciente->tutores()->count() === 1,
                'es_contacto_emergencia' => ! empty($t['es_contacto_emergencia']),
            ]);
            $this->asegurarPrincipal($paciente);
            Auditoria::registrar('actualizar_tutor', 'pacientes', "Actualización del tutor {$tutor->nombre_completo} ({$paciente->folio})", $tutor, $antes, $despues);
        });
    }

    public function desvincularTutor(Paciente $paciente, Tutor $tutor): void
    {
        if ($paciente->esMenor() && $paciente->tutores()->count() <= 1) {
            throw ValidationException::withMessages(['tutor' => 'Un paciente menor de edad debe conservar al menos un tutor.']);
        }
        DB::transaction(function () use ($paciente, $tutor) {
            $paciente->tutores()->detach($tutor->id);
            $this->asegurarPrincipal($paciente);
            Auditoria::registrar('desvincular_tutor', 'pacientes', "Tutor {$tutor->nombre_completo} desvinculado del expediente {$paciente->folio}", $paciente);
        });
    }

    public function asignar(Paciente $paciente, int $usuarioId, Usuario $actor): void
    {
        $especialista = Usuario::activos()->findOrFail($usuarioId);
        if (! $especialista->puedeSerResponsable()) {
            throw ValidationException::withMessages(['usuario_id' => 'Solo se pueden asignar Titulares, Terapeutas o Coordinadores.']);
        }
        $nueva = AsignacionPaciente::firstOrCreate(
            ['paciente_id' => $paciente->id, 'usuario_id' => $usuarioId, 'estado' => 'activa'],
            ['origen' => 'manual', 'asignado_por' => $actor->id, 'asignado_en' => now()],
        );
        if ($nueva->wasRecentlyCreated) {
            Auditoria::registrar('asignar', 'pacientes', "Paciente {$paciente->folio} asignado a {$especialista->nombre_completo}", $paciente);
            Notificador::enviar($especialista, 'paciente.asignado', 'Paciente asignado', "Se te asignó a {$paciente->nombre_completo} ({$paciente->folio}).", route('pacientes.show', $paciente), $paciente);
        }
    }

    public function finalizarAsignacion(AsignacionPaciente $a, Usuario $actor): void
    {
        $a->update(['estado' => 'finalizada', 'finalizado_en' => now()]);
        Auditoria::registrar('finalizar_asignacion', 'pacientes', "Fin de la asignación de {$a->usuario->nombre_completo} al paciente {$a->paciente->folio}", $a->paciente);
    }

    // ------------------------------------------------------------------ Internos

    private function tutorParaVincular(array $t, ?Usuario $actor, int $i): Tutor
    {
        if (! empty($t['tutor_id'])) {
            $existente = $actor ? Tutor::visiblesPara($actor)->find($t['tutor_id']) : null;
            if (! $existente) {
                throw ValidationException::withMessages(["tutores.{$i}.tutor_id" => 'El tutor elegido no existe o no está disponible para ti.']);
            }

            return $existente;
        }
        if ($actor) {
            $digitos = Tutor::soloDigitos($t['telefono_celular'] ?? '');
            $igual = Tutor::visiblesPara($actor)
                ->whereRaw('lower(nombre) = lower(?) and lower(apellido_paterno) = lower(?)', [trim($t['nombre']), trim($t['apellido_paterno'])])
                ->whereRaw("regexp_replace(telefono_celular, '\\D', '', 'g') = ?", [$digitos])->first();
            if ($igual) {
                throw ValidationException::withMessages(["tutores.{$i}.nombre" => "{$igual->nombre_completo} ({$igual->telefono_celular}) ya está registrado como tutor de otro expediente. Usa «Buscar tutor registrado» para vincularlo en lugar de capturarlo de nuevo."]);
            }
        }

        return Tutor::create(collect($t)->only(['nombre', 'apellido_paterno', 'apellido_materno', 'telefono_celular', 'telefono_casa', 'correo', 'direccion', 'contacto_adicional'])->all());
    }

    private function validarTutores(array $tutores, Carbon $nacimiento): void
    {
        if ($nacimiento->age < 18 && count($tutores) === 0) {
            throw ValidationException::withMessages(['tutores' => 'Un paciente menor de edad debe tener al menos un tutor responsable.']);
        }
        $elegidos = array_filter(array_column($tutores, 'tutor_id'));
        if (count($elegidos) !== count(array_unique($elegidos))) {
            throw ValidationException::withMessages(['tutores' => 'Elegiste el mismo tutor registrado más de una vez.']);
        }
    }

    private function guardarTutores(Paciente $paciente, array $tutores, bool $conservarPrincipal = false, ?Usuario $actor = null): void
    {
        $hayPrincipal = collect($tutores)->contains(fn ($t) => ! empty($t['es_principal']));
        if ($hayPrincipal) {
            $paciente->tutores()->newPivotStatement()->where('paciente_id', $paciente->id)->update(['es_principal' => false]);
        }
        foreach (array_values($tutores) as $i => $t) {
            $tutor = $this->tutorParaVincular($t, $actor, $i);
            $paciente->tutores()->attach($tutor->id, [
                'parentesco' => $t['parentesco'],
                'es_principal' => $hayPrincipal ? ! empty($t['es_principal']) : ($i === 0 && ! $conservarPrincipal),
                'es_contacto_emergencia' => ! empty($t['es_contacto_emergencia']),
            ]);
        }
        $this->asegurarPrincipal($paciente);
    }

    /** Garantiza exactamente un tutor principal cuando hay tutores. */
    private function asegurarPrincipal(Paciente $paciente): void
    {
        $tabla = DB::table('paciente_tutor')->where('paciente_id', $paciente->id);
        if ((clone $tabla)->count() > 0 && ! (clone $tabla)->where('es_principal', true)->exists()) {
            DB::table('paciente_tutor')->where('id', (clone $tabla)->orderBy('id')->value('id'))->update(['es_principal' => true]);
        }
        $paciente->unsetRelation('tutores');
    }
}