<?php

namespace App\Http\Controllers;

use App\Models\Cita;
use App\Services\Auditoria;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Bitácora administrativa (concentrado mensual de citas) e informe mensual en PDF.
 * Solo contiene datos administrativos: nunca observaciones clínicas ni resultados (RF15).
 */
class ReporteController extends Controller
{
    /** Estados que forman el plan del mes (programadas y ya atendidas); todas se muestran como «Programada». */
    public const ESTADOS_PLAN = ['programada', 'en_curso', 'completada'];

    private function periodo(Request $request): Carbon
    {
        $mes = $request->validate(['mes' => ['nullable', 'date_format:Y-m']])['mes'] ?? now()->format('Y-m');

        return Carbon::createFromFormat('Y-m-d', $mes.'-01')->startOfMonth();
    }

    /** Datos del periodo calendario exacto (RN10). */
    private function datos(Carbon $inicio): array
    {
        $fin = $inicio->copy()->endOfMonth();
        $citas = Cita::with('paciente:id,folio,nombre,apellido_paterno,apellido_materno', 'participantes.usuario.perfil', 'area', 'asistencia')
            ->whereBetween('inicia_en', [$inicio, $fin])
            ->orderBy('inicia_en')->get();
        $porEstado = $citas->countBy('estado');

        $terapeutas = $citas->flatMap(fn ($c) => $c->participantes)
            ->groupBy('usuario_id')
            ->map(function ($ps) use ($citas) {
                $u = $ps->first()->usuario;
                $ids = $ps->pluck('cita_id');
                $suyas = $citas->whereIn('id', $ids);

                return [
                    'nombre' => $u->nombre_completo,
                    'responsable' => $ps->where('papel', 'responsable')->count(),
                    'coterapeuta' => $ps->where('papel', 'co_terapeuta')->count(),
                    'completadas' => $suyas->where('estado', 'completada')->count(),
                    'inasistencias' => $suyas->where('estado', 'inasistencia')->count(),
                ];
            })->sortBy('nombre')->values();

        return [
            'inicio' => $inicio,
            'fin' => $fin,
            'citas' => $citas,
            'totales' => [
                'programadas' => $citas->count(),
                'completadas' => $porEstado['completada'] ?? 0,
                'inasistencias' => $porEstado['inasistencia'] ?? 0,
                'canceladas' => $porEstado['cancelada'] ?? 0,
                'reagendadas' => $porEstado['reagendada'] ?? 0,
                'pendientes' => ($porEstado['programada'] ?? 0) + ($porEstado['en_curso'] ?? 0),
                'pacientes_atendidos' => $citas->where('estado', 'completada')->pluck('paciente_id')->unique()->count(),
                'horas_atencion' => round($citas->where('estado', 'completada')->sum('duracion_minutos') / 60, 1),
            ],
            'porArea' => $citas->groupBy(fn ($c) => $c->area->nombre)->map->count()->sortDesc(),
            'terapeutas' => $terapeutas,
        ];
    }

    public function index(Request $request)
    {
        $inicio = $this->periodo($request);

        return view('reportes.index', $this->datos($inicio) + ['mes' => $inicio->format('Y-m')]);
    }

    /**
     * Plan de citas del mes (decisiones 1, 2 y R1): todas las citas agendadas del mes completo,
     * incluso las ya atendidas, presentadas como «Programada». Se excluyen las canceladas,
     * las reagendadas (su reemplazo sí aparece) y las inasistencias. Sin información clínica.
     */
    public function plan(Request $request)
    {
        $inicio = $this->periodo($request);
        $datos = $this->datosPlan($inicio);

        Auditoria::registrar('generar_reporte', 'reportes', 'Plan de citas en PDF de '.$inicio->translatedFormat('F Y'), null, null, ['mes' => $inicio->format('Y-m'), 'citas' => $datos['citas']->count()]);

        return Pdf::loadView('reportes.plan', $datos + ['generado_por' => $request->user()->nombre_completo, 'generado_en' => now()])
            ->setPaper('letter', 'portrait')->download('plan-de-citas-'.$inicio->format('Y-m').'.pdf');
    }

    /** Datos del plan de citas de un mes calendario completo. */
    public function datosPlan(Carbon $inicio): array
    {
        $fin = $inicio->copy()->endOfMonth();
        $citas = Cita::with('paciente:id,folio,nombre,apellido_paterno,apellido_materno', 'participantes.usuario.perfil', 'area')
            ->whereBetween('inicia_en', [$inicio, $fin])
            ->whereIn('estado', self::ESTADOS_PLAN)
            ->orderBy('inicia_en')->get();

        return [
            'inicio' => $inicio, 'fin' => $fin, 'citas' => $citas,
            'porDia' => $citas->groupBy(fn ($c) => $c->inicia_en->toDateString()),
        ];
    }

    public function pdf(Request $request)
    {
        $inicio = $this->periodo($request);
        $datos = $this->datos($inicio) + ['generado_por' => $request->user()->nombre_completo, 'generado_en' => now()];
        Auditoria::registrar('generar_reporte', 'reportes', 'Informe mensual en PDF de '.$inicio->translatedFormat('F Y'), null, null, ['mes' => $inicio->format('Y-m')]);

        return Pdf::loadView('reportes.pdf', $datos)
            ->setPaper('letter', 'landscape')
            ->download('informe-citas-'.$inicio->format('Y-m').'.pdf');
    }
}