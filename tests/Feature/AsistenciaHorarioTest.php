<?php

namespace Tests\Feature;

use App\Models\AuditoriaMovimiento;
use App\Models\Cita;
use Carbon\Carbon;
use Tests\TestCase;


class AsistenciaHorarioTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Mediodía fijo: las citas de prueba (±30 min, +1 h) nunca cruzan la medianoche.
        $this->travelTo(now()->setTime(12, 0));
    }

    private function escenario(Carbon $inicio): array
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $cita = $this->cita($admin, $this->paciente($admin), $t, null, $inicio, historica: $inicio->isPast());

        return [$t, $cita];
    }

    public function test_asistio_solo_desde_la_hora_de_inicio(): void
    {
        [$t, $cita] = $this->escenario(now()->addMinutes(30));
        $this->actingAs($t)->post(route('citas.asistencia', $cita), ['asistio' => 1])->assertSessionHasErrors('asistencia');
        $this->assertSame('programada', $cita->fresh()->estado);

        $this->travel(31)->minutes();
        $this->actingAs($t)->post(route('citas.asistencia', $cita), ['asistio' => 1])->assertSessionHasNoErrors();
        $this->assertSame('en_curso', $cita->fresh()->estado);
    }

    public function test_no_asistio_solo_despues_de_15_minutos_de_tolerancia(): void
    {
        [$t, $cita] = $this->escenario(now()->subMinutes(10));
        $this->actingAs($t)->post(route('citas.asistencia', $cita), ['asistio' => 0])->assertSessionHasErrors('asistencia');
        $this->assertFalse($cita->fresh()->admiteRegistrarInasistencia());
        $this->assertTrue($cita->fresh()->admiteRegistrarAsistio());

        $this->travel(6)->minutes();
        $this->assertTrue($cita->fresh()->admiteRegistrarInasistencia());
        $this->actingAs($t)->post(route('citas.asistencia', $cita), ['asistio' => 0])->assertSessionHasNoErrors();
        $this->assertSame('inasistencia', $cita->fresh()->estado);
    }

    public function test_despues_del_horario_se_registra_sin_limite_y_queda_auditado_como_tardio(): void
    {
        [$t, $cita] = $this->escenario(now()->subDays(3)->setTime(10, 0));
        $this->assertSame('sin_asistencia', $cita->situacion());
        $this->assertSame(1, Cita::asistenciaSinRegistrar()->count());

        $this->actingAs($t)->post(route('citas.asistencia', $cita), ['asistio' => 1])->assertSessionHasNoErrors();
        $mov = AuditoriaMovimiento::where('accion', 'asistencia')->latest('id')->first();
        $this->assertStringContainsString('después del horario', $mov->descripcion);
        $this->assertSame(0, Cita::asistenciaSinRegistrar()->count());
        $this->assertSame('bitacora_pendiente', $cita->fresh()->situacion());
    }

    public function test_situacion_calculada_segun_estado_y_hora(): void
    {
        [, $futura] = $this->escenario(now()->addDay()->setTime(10, 0));
        $this->assertSame('programada', $futura->situacion());
        [, $enHorario] = $this->escenario(now()->subMinutes(5));
        $this->assertSame('en_horario', $enHorario->situacion());
        $this->assertSame('En horario · sin asistencia', $enHorario->etiquetaSituacion());
    }

    public function test_el_panel_del_coordinador_muestra_asistencias_sin_registrar(): void
    {
        $coord = $this->usuario(['coordinador']);
        [, $cita] = $this->escenario(now()->subDays(2)->setTime(9, 0));
        $this->actingAs($coord)->get(route('panel'))->assertOk()
            ->assertSee('Asistencias sin registrar')->assertSee($cita->paciente->nombre);
    }

    public function test_la_vista_de_la_cita_muestra_solo_el_boton_que_aplica(): void
    {
        [$t, $cita] = $this->escenario(now()->subMinutes(5));
        $this->actingAs($t)->get(route('citas.show', $cita))->assertOk()
            ->assertSee('>Asistió</button>', false)->assertDontSee('>No asistió</button>', false)
            ->assertSee('«No asistió» se habilita a las');
    }
}
