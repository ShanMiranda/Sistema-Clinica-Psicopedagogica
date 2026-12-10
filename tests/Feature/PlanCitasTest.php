<?php

namespace Tests\Feature;

use App\Http\Controllers\ReporteController;
use App\Models\Cita;
use App\Services\Agenda;
use Tests\TestCase;

class PlanCitasTest extends TestCase
{
    public function test_plan_incluye_programadas_y_atendidas_del_mes_y_excluye_las_demas(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(12, 0));
        $admin = $this->usuario(['administrativo']);
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);
        $dia = fn (int $d, int $h) => now()->setDate(2026, 11, $d)->setTime($h, 0);

        $atendida = $this->cita($admin, $this->paciente($admin, ['nombre' => 'Alma']), $t, null, $dia(3, 9), historica: true);
        $this->actingAs($t)->post(route('bitacoras.store', $atendida), [
            'accion' => 'registrar', 'confirmar_asistencia' => 1, 'objetivo' => 'Objetivo clínico secreto', 'descripcion_actividad' => 'Actividad',
            'observaciones' => 'Obs', 'hora_inicio' => '09:00', 'hora_termino' => '10:00',
        ]);
        $this->assertSame('completada', $atendida->fresh()->estado);
        $enCurso = $this->cita($admin, $this->paciente($admin, ['nombre' => 'Bruno']), $t, null, $dia(4, 9), historica: true);
        $this->actingAs($coord)->post(route('citas.asistencia', $enCurso), ['asistio' => 1]);
        $inasistencia = $this->cita($admin, $this->paciente($admin, ['nombre' => 'Ciro']), $t, null, $dia(5, 9), historica: true);
        $this->actingAs($coord)->post(route('citas.asistencia', $inasistencia), ['asistio' => 0]);
        $futura = $this->cita($admin, $this->paciente($admin, ['nombre' => 'Dana']), $t, null, $dia(25, 11));
        $cancelada = $this->cita($admin, $this->paciente($admin, ['nombre' => 'Elsa']), $t, null, $dia(26, 11));
        app(Agenda::class)->cancelar($cancelada->load('paciente', 'participantes'), 'Prueba', $admin);
        $this->cita($admin, $this->paciente($admin, ['nombre' => 'Fabio']), $t, null, now()->setDate(2026, 12, 2)->setTime(9, 0));
        $original = $this->cita($admin, $this->paciente($admin, ['nombre' => 'Gael']), $t, null, $dia(27, 9));
        $this->actingAs($admin)->post(route('citas.reagendar', $original), [
            'area_clinica_id' => $this->area(), 'fecha' => '2026-11-28', 'hora_inicio' => '10:00', 'hora_fin' => '11:00',
            'responsable_id' => $t->id, 'motivo' => 'A petición del tutor',
        ])->assertRedirect();
        $reemplazo = Cita::where('reagendada_de_id', $original->id)->firstOrFail();

        $datos = app(ReporteController::class)->datosPlan(now()->startOfMonth());
        $this->assertEqualsCanonicalizing([$atendida->id, $enCurso->id, $futura->id, $reemplazo->id], $datos['citas']->pluck('id')->all());

        $html = view('reportes.plan', $datos + ['generado_por' => 'Prueba', 'generado_en' => now()])->render();
        $this->assertStringContainsString('Plan de citas · Noviembre 2026', $html);
        $this->assertSame(4, substr_count($html, '>Programada<'));
        foreach (['Alma', 'Bruno', 'Dana', 'Gael'] as $presente) {
            $this->assertStringContainsString($presente, $html);
        }
        foreach (['En curso', 'Completada', 'Atendida', 'Inasistencia', 'Cancelada', 'Ciro', 'Elsa', 'Fabio', 'Objetivo clínico secreto'] as $ausente) {
            $this->assertStringNotContainsString($ausente, $html);
        }
        $this->assertSame(8, Cita::count());
    }

    public function test_el_administrativo_descarga_el_plan_y_el_terapeuta_no(): void
    {
        $admin = $this->usuario(['administrativo']);
        $r = $this->actingAs($admin)->get(route('reportes.plan', ['mes' => now()->format('Y-m')]))->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertStringContainsString('plan-de-citas-'.now()->format('Y-m').'.pdf', $r->headers->get('Content-Disposition'));
        $this->actingAs($admin)->get(route('reportes.index'))->assertOk()->assertSee('Mostrar mes')->assertSee('Plan de citas (PDF)');

        $this->actingAs($this->usuario(['terapeuta']))->get(route('reportes.plan'))->assertForbidden();
    }
}