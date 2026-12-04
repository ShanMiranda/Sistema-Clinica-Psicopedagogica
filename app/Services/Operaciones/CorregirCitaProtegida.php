<?php

namespace App\Services\Operaciones;

use App\Models\Cita;
use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Services\Agenda;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** RN08: corregir fecha, hora o especialistas de una cita completada o cuyo horario ya pasó. */
class CorregirCitaProtegida implements OperacionCritica
{
    public function __construct(private Agenda $agenda) {}

    public function etiqueta(): string
    {
        return 'Corregir fecha, hora o especialistas de una cita pasada';
    }

    public function objetivo(array $carga): Model
    {
        return Cita::findOrFail($carga['cita_id']);
    }

    public function validarCarga(array $carga, Usuario $actor): void
    {
        $cita = $this->objetivo($carga);
        abort_unless($actor->tieneAlgunPermiso('citas.reagendar'), 403);
        if (in_array($cita->estado, ['cancelada', 'reagendada'], true)) {
            throw ValidationException::withMessages(['cita' => 'No se pueden corregir citas canceladas o reagendadas.']);
        }
    }

    public function valoresActuales(array $carga): array
    {
        $cita = $this->objetivo($carga)->load('participantes');

        return [
            'estado' => $cita->estado,
            'inicia_en' => $cita->inicia_en->format('Y-m-d H:i'),
            'termina_en' => $cita->termina_en->format('Y-m-d H:i'),
            'responsable_id' => $cita->idResponsable(),
            'coterapeuta_id' => $cita->idCoterapeuta(),
        ];
    }

    public function describir(array $carga): array
    {
        $cita = $this->objetivo($carga)->load('paciente', 'participantes.usuario.perfil');
        $nombre = fn ($id) => $id ? (Usuario::with('perfil')->find($id)?->nombre_completo ?? '—') : 'Sin co-terapeuta';

        return [
            'Cita' => "#{$cita->id} · {$cita->paciente->nombre_completo}",
            'Horario actual' => $cita->inicia_en->format('d/m/Y H:i').' – '.$cita->termina_en->format('H:i'),
            'Horario corregido' => Carbon::parse($carga['inicia_en'])->format('d/m/Y H:i').' – '.Carbon::parse($carga['termina_en'])->format('H:i'),
            'Responsable actual' => $nombre($cita->idResponsable()),
            'Responsable corregido' => $nombre($carga['responsable_id']),
            'Co-terapeuta corregido' => $nombre($carga['coterapeuta_id'] ?? null),
        ];
    }

    public function ejecutar(array $carga, Usuario $actor, SolicitudAutorizacion $autorizacion): mixed
    {
        return $this->agenda->corregirProtegida(
            $this->objetivo($carga),
            Carbon::parse($carga['inicia_en']),
            Carbon::parse($carga['termina_en']),
            (int) $carga['responsable_id'],
            isset($carga['coterapeuta_id']) ? (int) $carga['coterapeuta_id'] : null,
            $actor,
            $autorizacion->id,
            $autorizacion->justificacion,
        );
    }
}