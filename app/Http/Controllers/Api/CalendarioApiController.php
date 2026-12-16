<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cita;
use App\Models\Paciente;
use App\Services\Agenda;
use Carbon\Carbon;
use Illuminate\Http\Request;


class CalendarioApiController extends Controller
{
    public function citas(Request $request)
    {
        $datos = $request->validate([
            'desde' => ['required', 'date'], 'hasta' => ['required', 'date', 'after:desde'],
            'ambito' => ['nullable', 'in:general,mias'], 'especialista' => ['nullable', 'integer'], 'area' => ['nullable', 'integer'],
            'estado' => ['nullable', 'string'],
        ]);
        $desde = Carbon::parse($datos['desde']);
        $hasta = Carbon::parse($datos['hasta']);
        abort_if($desde->diffInDays($hasta) > 62, 422, 'El rango máximo es de dos meses.');
        $yo = $request->user();
        $puedeVerGeneral = $yo->tienePermiso('calendario.general');
        $ambito = $datos['ambito'] ?? ($puedeVerGeneral ? 'general' : 'mias');
        if (! $puedeVerGeneral && $ambito !== 'mias') {
            abort(403, 'Solo puedes consultar tu calendario personal.');
        }

        $citas = Cita::with('paciente:id,folio,nombre,apellido_paterno,apellido_materno', 'participantes.usuario.perfil', 'area', 'asistencia', 'bitacora:id,cita_id,estado')
            ->enRango($desde, $hasta)
            ->when($ambito === 'mias' || ! $puedeVerGeneral, fn ($q) => $q->deUsuario($yo->id))
            ->when($datos['especialista'] ?? null, fn ($q, $id) => $q->deUsuario((int) $id))
            ->when($datos['area'] ?? null, fn ($q, $a) => $q->where('area_clinica_id', $a))
            ->when($datos['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e), fn ($q) => $q->where('estado', '<>', 'reagendada'))
            ->orderBy('inicia_en')->get();

        return response()->json(['citas' => $citas->map(fn ($c) => $this->formatear($c, $yo))]);
    }

    public function cita(Request $request, Cita $cita)
    {
        $yo = $request->user();
        $this->authorize('ver', $cita);
        $cita->load('paciente', 'participantes.usuario.perfil', 'area', 'asistencia.registrador.perfil', 'bitacora', 'agendador.perfil', 'citaOriginal', 'citaReagendada');

        return response()->json(['cita' => $this->formatear($cita, $yo, true)]);
    }

    /** Ocupación de especialistas para un intervalo (antes de guardar). */
    public function disponibilidad(Request $request, Agenda $agenda)
    {
        $datos = $request->validate(['inicio' => ['required', 'date'], 'fin' => ['required', 'date', 'after:inicio'], 'excluir' => ['nullable', 'integer'], 'paciente' => ['nullable', 'integer']]);
        $inicio = Carbon::parse($datos['inicio']);
        $fin = Carbon::parse($datos['fin']);
        $ocupados = $agenda->ocupados($inicio, $fin, $datos['excluir'] ?? null);

        $pacienteOcupado = ! empty($datos['paciente']) && Cita::activas()->where('paciente_id', $datos['paciente'])->enRango($inicio, $fin)
            ->when($datos['excluir'] ?? null, fn ($q, $id) => $q->where('id', '<>', $id))->exists();

        return response()->json([
            'paciente_ocupado' => $pacienteOcupado,
            'especialistas' => $agenda->especialistas()->map(fn ($u) => [
                'id' => $u->id,
                'nombre' => $u->nombre_completo,
                'roles' => $u->roles->pluck('nombre')->implode(', '),
                'puede_ser_responsable' => $u->puedeSerResponsable(),
                'ocupado' => $ocupados->has($u->id),
                'conflictos' => $ocupados->get($u->id, collect())->map(fn ($p) => $p->cita->inicia_en->format('H:i').'–'.$p->cita->termina_en->format('H:i'))->values(),
            ])->values(),
        ]);
    }

    /** Vista de disponibilidad del día: bloques ocupados por especialista. */
    public function disponibilidadDia(Request $request, Agenda $agenda)
    {
        $fecha = Carbon::parse($request->validate(['fecha' => ['required', 'date']])['fecha']);
        $citas = Cita::with('participantes', 'paciente:id,nombre,apellido_paterno')->activas()
            ->whereBetween('inicia_en', [$fecha->copy()->startOfDay(), $fecha->copy()->endOfDay()])->get();

        return response()->json(['especialistas' => $agenda->especialistas()->map(function ($u) use ($citas) {
            $bloques = $citas->filter(fn ($c) => $c->participa($u))->map(fn ($c) => [
                'inicio' => $c->inicia_en->format('H:i'), 'fin' => $c->termina_en->format('H:i'),
                'papel' => $c->idResponsable() === $u->id ? 'Responsable' : 'Co-terapeuta',
                'paciente' => $c->paciente->nombre.' '.$c->paciente->apellido_paterno, 'estado' => $c->estado,
            ])->sortBy('inicio')->values();

            return ['id' => $u->id, 'nombre' => $u->nombre_completo, 'bloques' => $bloques];
        })->values()]);
    }

    public function buscarPacientes(Request $request)
    {
        $q = trim((string) $request->get('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['pacientes' => []]);
        }
        $pacientes = Paciente::visiblesPara($request->user())->where('estado_expediente', 'activo')
            ->where(fn ($w) => $w->whereRaw("(nombre || ' ' || apellido_paterno || ' ' || coalesce(apellido_materno,'')) ilike ?", ["%{$q}%"])->orWhere('folio', 'ilike', "%{$q}%"))
            ->with('area:id,nombre')->orderBy('apellido_paterno')->limit(12)->get();

        return response()->json(['pacientes' => $pacientes->map(fn ($p) => [
            'id' => $p->id, 'folio' => $p->folio, 'nombre' => $p->nombre_completo, 'edad' => $p->edad_legible,
            'area_id' => $p->area_clinica_id, 'area' => $p->area?->nombre,
        ])]);
    }

    private function formatear(Cita $c, $yo, bool $detalle = false): array
    {
        $responsable = $c->participantes->firstWhere('papel', 'responsable');
        $co = $c->participantes->firstWhere('papel', 'co_terapeuta');
        $datos = [
            'id' => $c->id,
            'inicio' => $c->inicia_en->toIso8601String(),
            'fin' => $c->termina_en->toIso8601String(),
            'estado' => $c->estado,
            'estado_texto' => $c->etiquetaSituacion(),
            'situacion' => $c->situacion(),
            'paciente' => $c->paciente->nombre_completo,
            'area' => $c->area->nombre,
            'color' => $c->area->color,
            'responsable' => $responsable?->usuario->nombre_completo,
            'responsable_id' => $responsable?->usuario_id,
            'coterapeuta' => $co?->usuario->nombre_completo,
            'requiere_coterapeuta' => $c->requiere_coterapeuta,
            'asistencia' => $c->asistencia ? ($c->asistencia->asistio ? 'asistio' : 'no_asistio') : null,
            'bitacora' => $c->bitacora?->estado,
            'mia' => $c->participa($yo),
            'url' => route('citas.show', $c),
        ];
        if ($detalle) {
            $datos += [
                'folio' => $c->paciente->folio,
                'duracion' => $c->duracion_minutos,
                'observaciones' => $c->observaciones_administrativas,
                'agendada_por' => $c->agendador?->nombre_completo,
                'reagendada_de' => $c->citaOriginal ? route('citas.show', $c->citaOriginal) : null,
                'acciones' => [
                    'asistencia' => $yo->can('registrarAsistencia', $c) && ($c->admiteRegistrarAsistio() || $c->admiteRegistrarInasistencia()),
                    'asistio' => $yo->can('registrarAsistencia', $c) && $c->admiteRegistrarAsistio(),
                    'no_asistio' => $yo->can('registrarAsistencia', $c) && $c->admiteRegistrarInasistencia(),
                    'editar' => $yo->can('editar', $c),
                    'reagendar' => $yo->can('reagendar', $c),
                    'cancelar' => $yo->can('cancelar', $c),
                    'bitacora' => $yo->can('registrarBitacora', $c) || $yo->can('verBitacora', $c),
                    'expediente' => $yo->can('ver', $c->paciente),
                ],
                'url_bitacora' => route('bitacoras.show', $c),
                'url_expediente' => route('pacientes.show', $c->paciente),
            ];
        }

        return $datos;
    }
}