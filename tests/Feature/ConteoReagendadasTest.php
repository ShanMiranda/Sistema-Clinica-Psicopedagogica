<?php

namespace Tests\Feature;

use App\Http\Controllers\ReporteController;
use App\Models\Cita;
use App\Services\Agenda;
use Carbon\Carbon;
use ReflectionMethod;
use Tests\TestCase;

/** Los conteos del reporte y del expediente deben contar cada cita una sola vez.*/
class ConteoReagendadasTest extends TestCase
{
    private function datosDelMes(Carbon $inicio): array
    {
        $metodo = new ReflectionMethod(ReporteController::class, 'datos');

        return $metodo->invoke(app(ReporteController::class), $inicio);
    }

    public function test_reagendar_no_duplica_citas_en_el_reporte(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(12, 0));
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $paciente = $this->paciente($admin);

        $original = $this->cita($admin, $paciente, $t, null, now()->setDate(2026, 11, 27)->setTime(9, 0));
        $this->actingAs($admin)->post(route('citas.reagendar', $original), [
            'area_clinica_id' => $this->area(), 'fecha' => '2026-11-28', 'hora_inicio' => '10:00', 'hora_fin' => '11:00',
            'responsable_id' => $t->id, 'motivo' => 'A petición del tutor',
        ])->assertRedirect();

        $this->assertSame(2, Cita::whereBetween('inicia_en', [now()->startOfMonth(), now()->endOfMonth()])->count(), 'La base conserva ambos registros.');

        $datos = $this->datosDelMes(now()->startOfMonth());
        $this->assertSame(1, $datos['totales']['total']);
        $this->assertSame(1, $datos['totales']['programadas']);
        $this->assertSame(1, $datos['totales']['reagendadas']);
        $this->assertSame(0, $datos['totales']['canceladas']);
        $this->assertSame(1, $datos['porArea']->sum());
        $this->assertSame(1, $datos['terapeutas']->firstWhere('nombre', $t->nombre_completo)['responsable']);
    }

    public function test_canceladas_cuentan_en_el_total_pero_no_en_programadas(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(12, 0));
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $paciente = $this->paciente($admin);

        $cancelada = $this->cita($admin, $paciente, $t, null, now()->setDate(2026, 11, 26)->setTime(9, 0));
        app(Agenda::class)->cancelar($cancelada->load('paciente', 'participantes'), 'Prueba', $admin);

        $datos = $this->datosDelMes(now()->startOfMonth());
        $this->assertSame(1, $datos['totales']['total']);
        $this->assertSame(0, $datos['totales']['programadas']);
        $this->assertSame(1, $datos['totales']['canceladas']);
    }

    public function test_el_expediente_muestra_la_cita_vigente_con_su_origen(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(12, 0));
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $paciente = $this->paciente($admin, ['nombre' => 'Gael']);

        $original = $this->cita($admin, $paciente, $t, null, now()->setDate(2026, 11, 27)->setTime(9, 0));
        $this->actingAs($admin)->post(route('citas.reagendar', $original), [
            'area_clinica_id' => $this->area(), 'fecha' => '2026-11-28', 'hora_inicio' => '10:00', 'hora_fin' => '11:00',
            'responsable_id' => $t->id, 'motivo' => 'Motivo',
        ]);

        $html = $this->actingAs($admin)->get(route('pacientes.show', [$paciente, 'pestana' => 'citas']))->assertOk()->getContent();
        $this->assertStringContainsString('Reagendada desde 27/11/2026 09:00', $html);
        $this->assertStringContainsString('1 citas', $html);
    }
}
