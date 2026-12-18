<?php

namespace App\Services\Operaciones;

use App\Http\Requests\PacienteRequest;
use App\Models\Paciente;
use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Rules\Curp;
use App\Services\Auditoria;
use App\Services\Notificador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/** Datos de identidad del paciente (nombre, fecha de nacimiento, CURP) después del registro. */
class EditarIdentidadPaciente implements OperacionCritica
{
    public function etiqueta(): string
    {
        return 'Modificar datos de identidad de un paciente';
    }

    public function objetivo(array $carga): Model
    {
        return Paciente::findOrFail($carga['paciente_id']);
    }

    public function validarCarga(array $carga, Usuario $actor): void
    {
        $p = $this->objetivo($carga);
        abort_unless(Gate::forUser($actor)->allows('editar', $p), 403);
        Validator::make($carga['campos'] ?? [], [
            'nombre' => ['required', 'string', 'max:80'],
            'apellido_paterno' => ['required', 'string', 'max:80'],
            'apellido_materno' => ['nullable', 'string', 'max:80'],
            'fecha_nacimiento' => PacienteRequest::reglasFechaNacimiento(),
            'curp' => ['nullable', new Curp($carga['campos']['fecha_nacimiento'] ?? null, $p->sexo), 'unique:pacientes,curp,'.$p->id],
        ], PacienteRequest::mensajesFechaNacimiento())->validate();
    }

    public function valoresActuales(array $carga): array
    {
        $p = $this->objetivo($carga);

        return collect(Paciente::CAMPOS_IDENTIDAD)->mapWithKeys(fn ($c) => [$c => $p->{$c} instanceof \DateTimeInterface ? $p->{$c}->format('Y-m-d') : $p->{$c}])->all();
    }

    public function describir(array $carga): array
    {
        $p = $this->objetivo($carga);
        $filas = ['Paciente' => "{$p->folio} · {$p->nombre_completo}"];
        foreach (Paciente::CAMPOS_IDENTIDAD as $c) {
            $antes = $p->{$c} instanceof \DateTimeInterface ? $p->{$c}->format('Y-m-d') : ($p->{$c} ?? '');
            if ((string) $antes !== (string) ($carga['campos'][$c] ?? '')) {
                $filas[ucfirst(str_replace('_', ' ', $c))] = ($antes ?: '—').' → '.(($carga['campos'][$c] ?? '') ?: '—');
            }
        }

        return $filas;
    }

    public function ejecutar(array $carga, Usuario $actor, SolicitudAutorizacion $autorizacion): mixed
    {
        $p = $this->objetivo($carga);
        $p->fill($carga['campos']);
        [$antes, $despues] = Auditoria::diferencias($p);
        $p->save();
        Auditoria::registrar('correccion_critica', 'pacientes', "Modificación de identidad del paciente {$p->folio}", $p,
            $antes, $despues, $autorizacion->justificacion, $autorizacion->id, $actor);
        Notificador::aCoordinadores('paciente.identidad', 'Datos de identidad modificados',
            "Se modificaron datos de identidad del paciente {$p->folio} ({$p->nombre_completo}).", route('pacientes.show', $p), $p);

        return $p;
    }
}