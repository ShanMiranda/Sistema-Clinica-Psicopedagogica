<?php

namespace App\Services\Operaciones;

use App\Models\Cita;
use App\Models\Paciente;
use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Services\Agenda;
use App\Services\Auditoria;
use App\Services\Notificador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;

/** Suspensión, baja lógica o reactivación de un expediente (solo coordinador). */
class CambiarEstadoExpediente implements OperacionCritica
{
    public function __construct(private Agenda $agenda) {}

    public function etiqueta(): string
    {
        return 'Cambiar el estado de un expediente';
    }

    public function objetivo(array $carga): Model
    {
        return Paciente::withTrashed()->findOrFail($carga['paciente_id']);
    }

    public function validarCarga(array $carga, Usuario $actor): void
    {
        abort_unless($actor->tienePermiso('pacientes.suspender'), 403);
        Validator::make($carga, [
            'estado' => ['required', 'in:activo,suspendido,baja'],
            'motivo' => ['required', 'string', 'min:5', 'max:1000'],
        ])->validate();
    }

    public function valoresActuales(array $carga): array
    {
        return ['estado_expediente' => $this->objetivo($carga)->estado_expediente];
    }

    public function describir(array $carga): array
    {
        $p = $this->objetivo($carga);

        return [
            'Paciente' => "{$p->folio} · {$p->nombre_completo}",
            'Estado' => Paciente::ESTADOS[$p->estado_expediente].' → '.Paciente::ESTADOS[$carga['estado']],
            'Motivo' => $carga['motivo'],
        ];
    }

    public function ejecutar(array $carga, Usuario $actor, SolicitudAutorizacion $autorizacion): mixed
    {
        $p = $this->objetivo($carga);
        $antes = $p->estado_expediente;
        $p->forceFill(['estado_expediente' => $carga['estado'], 'motivo_estado' => $carga['motivo']])->save();
        if ($carga['estado'] === 'baja' && ! $p->trashed()) {
            $p->delete();
        } elseif ($carga['estado'] !== 'baja' && $p->trashed()) {
            $p->restore();
        }

        // Las citas futuras de un expediente suspendido o dado de baja se cancelan.
        if ($carga['estado'] !== 'activo') {
            Cita::where('paciente_id', $p->id)->where('estado', 'programada')->where('inicia_en', '>', now())->get()
                ->each(fn ($c) => $this->agenda->cancelar($c, 'Expediente '.Paciente::ESTADOS[$carga['estado']].': '.$carga['motivo'], $actor));
        }

        Auditoria::registrar('cambiar_estado', 'pacientes', "Expediente {$p->folio}: ".Paciente::ESTADOS[$antes].' → '.Paciente::ESTADOS[$carga['estado']], $p,
            ['estado_expediente' => $antes], ['estado_expediente' => $carga['estado']], $autorizacion->justificacion, $autorizacion->id, $actor);
        Notificador::aCoordinadores('paciente.estado', 'Cambio de estado de expediente',
            "El expediente {$p->folio} ({$p->nombre_completo}) cambió a ".Paciente::ESTADOS[$carga['estado']].'.', route('pacientes.show', $p), $p);

        return $p;
    }
}