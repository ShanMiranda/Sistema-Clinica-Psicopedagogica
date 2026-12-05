<?php

namespace App\Http\Controllers;

use App\Models\AreaClinica;
use App\Models\Cita;
use App\Services\Agenda;
use App\Services\Autorizaciones;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Agendamiento y gestión de citas. Solo Administrativo y Coordinador agendan / reagendan
 * (permisos citas.*); Titulares y Terapeutas consultan.
 */
class CitaController extends Controller
{
    private function reglas(bool $conPaciente = true, bool $conHorario = true): array
    {
        return array_filter([
            'paciente_id' => $conPaciente ? ['required', 'integer', 'exists:pacientes,id'] : null,
            'area_clinica_id' => ['required', 'integer', 'exists:areas_clinicas,id'],
            'fecha' => $conHorario ? ['required', 'date_format:Y-m-d'] : null,
            'hora_inicio' => $conHorario ? ['required', 'date_format:H:i'] : null,
            'hora_fin' => $conHorario ? ['required', 'date_format:H:i'] : null,
            'responsable_id' => ['required', 'integer', 'exists:usuarios,id'],
            'requiere_coterapeuta' => ['nullable', 'boolean'],
            'coterapeuta_id' => ['nullable', 'integer', 'exists:usuarios,id'],
            'observaciones_administrativas' => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function mensajes(): array
    {
        return [
            'paciente_id.required' => 'Selecciona un paciente.',
            'responsable_id.required' => 'Selecciona al terapeuta responsable.',
            'area_clinica_id.required' => 'Selecciona el módulo (área clínica).',
            'hora_inicio.required' => 'Indica la hora de inicio.',
            'hora_fin.required' => 'Indica la hora de término.',
        ];
    }

    private function preparar(array $d): array
    {
        if (isset($d['fecha'])) {
            $d['inicia_en'] = Carbon::parse("{$d['fecha']} {$d['hora_inicio']}");
            $d['termina_en'] = Carbon::parse("{$d['fecha']} {$d['hora_fin']}");
        }
        $d['requiere_coterapeuta'] = (bool) ($d['requiere_coterapeuta'] ?? false);
        if (! $d['requiere_coterapeuta']) {
            $d['coterapeuta_id'] = $d['coterapeuta_id'] ?? null;
        }

        return $d;
    }

    public function store(Request $request, Agenda $agenda)
    {
        $d = $this->preparar($request->validate($this->reglas(), $this->mensajes()));
        $cita = $agenda->agendar($d, $request->user());

        return $request->expectsJson()
            ? response()->json(['message' => 'Cita agendada.', 'id' => $cita->id, 'url' => route('citas.show', $cita)], 201)
            : redirect()->route('citas.show', $cita)->with('exito', 'Cita agendada.');
    }

    public function show(Request $request, Cita $cita, Agenda $agenda)
    {
        $this->authorize('ver', $cita);
        $cita->load('paciente.tutores', 'participantes.usuario.perfil', 'area', 'asistencia.registrador.perfil', 'bitacora', 'agendador.perfil',
            'historialEstados.usuario.perfil', 'citaOriginal', 'citaReagendada', 'observaciones.autor.perfil');

        return view('citas.show', [
            'cita' => $cita,
            'areas' => AreaClinica::activas()->get(),
            'especialistas' => $request->user()->tienePermiso('citas.reagendar') ? $agenda->especialistas() : collect(),
        ]);
    }

    public function update(Request $request, Cita $cita, Agenda $agenda)
    {
        $this->authorize('editar', $cita);
        $d = $this->preparar($request->validate($this->reglas(false, false), $this->mensajes()));
        $agenda->actualizar($cita, $d, $request->user());

        return back()->with('exito', 'Cita actualizada.');
    }

    public function reagendar(Request $request, Cita $cita, Agenda $agenda)
    {
        $this->authorize('reagendar', $cita);
        $d = $this->preparar($request->validate($this->reglas(false) + ['motivo' => ['nullable', 'string', 'max:500']], $this->mensajes()));
        $nueva = $agenda->reagendar($cita->load('paciente', 'participantes'), $d, $request->user(), $d['motivo'] ?? null);

        return $request->expectsJson()
            ? response()->json(['message' => 'Cita reagendada.', 'id' => $nueva->id, 'url' => route('citas.show', $nueva)])
            : redirect()->route('citas.show', $nueva)->with('exito', 'Cita reagendada. La cita original se conserva en el historial.');
    }

    public function cancelar(Request $request, Cita $cita, Agenda $agenda)
    {
        $this->authorize('cancelar', $cita);
        $motivo = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:500']], ['motivo.required' => 'Indica el motivo de la cancelación.'])['motivo'];
        $agenda->cancelar($cita->load('paciente', 'participantes'), $motivo, $request->user());

        return back()->with('exito', 'Cita cancelada.');
    }

    public function asistencia(Request $request, Cita $cita, Agenda $agenda)
    {
        $this->authorize('registrarAsistencia', $cita);
        $d = $request->validate(['asistio' => ['required', 'boolean'], 'notas' => ['nullable', 'string', 'max:500']]);
        $agenda->registrarAsistencia($cita->load('paciente', 'participantes'), (bool) $d['asistio'], $request->user(), $d['notas'] ?? null);
        $mensaje = $d['asistio'] ? 'Asistencia registrada.' : 'Inasistencia registrada.';

        return $request->expectsJson() ? response()->json(['message' => $mensaje]) : back()->with('exito', $mensaje);
    }

    /** RN08: corrección de una cita protegida con autorización del coordinador. */
    public function corregirForm(Request $request, Cita $cita, Agenda $agenda)
    {
        $this->authorize('corregir', $cita);

        return view('citas.corregir', ['cita' => $cita->load('paciente', 'participantes.usuario.perfil'), 'especialistas' => $agenda->especialistas()]);
    }

    public function corregir(Request $request, Cita $cita, Autorizaciones $autorizaciones)
    {
        $this->authorize('corregir', $cita);
        $d = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'], 'hora_inicio' => ['required', 'date_format:H:i'], 'hora_fin' => ['required', 'date_format:H:i'],
            'responsable_id' => ['required', 'integer', 'exists:usuarios,id'], 'coterapeuta_id' => ['nullable', 'integer', 'exists:usuarios,id'],
        ]);
        $carga = [
            'cita_id' => $cita->id,
            'inicia_en' => "{$d['fecha']} {$d['hora_inicio']}",
            'termina_en' => "{$d['fecha']} {$d['hora_fin']}",
            'responsable_id' => (int) $d['responsable_id'],
            'coterapeuta_id' => isset($d['coterapeuta_id']) ? (int) $d['coterapeuta_id'] : null,
        ];
        $r = $autorizaciones->procesar($request, 'cita.corregir_protegida', $carga, $request->user());

        return PacienteController::respuestaAutorizacion($r, route('citas.show', $cita), 'Cita corregida.');
    }
}