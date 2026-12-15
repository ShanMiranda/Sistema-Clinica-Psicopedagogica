<?php

namespace Tests\Feature;

use App\Models\Configuracion;
use App\Models\SolicitudAutorizacion;
use Tests\TestCase;

class AjustesParametrosTest extends TestCase
{
    private function valores(array $extra = []): array
    {
        return array_merge(['duracion_sesion_minutos' => 50, 'intervalo_calendario_minutos' => 30, 'horas_correccion_bitacora' => 24, 'horas_autorizacion_remota' => 72], $extra);
    }

    public function test_los_parametros_muestran_su_unidad_y_no_la_vigencia_presencial(): void
    {
        $coord = $this->usuario(['coordinador']);
        $this->actingAs($coord)->get(route('ajustes.index'))->assertOk()
            ->assertSee('Intervalo para elegir la hora de las citas (minutos)')
            ->assertSee('Plazo para corregir una bitácora sin autorización (horas)')
            ->assertSee('Plazo para resolver una solicitud remota (horas)')
            ->assertDontSee('minutos_autorizacion_presencial')
            ->assertDontSee('autorización presencial');
    }

    public function test_guardar_conserva_el_valor_oculto_y_valida_rangos(): void
    {
        $coord = $this->usuario(['coordinador']);
        $antes = Configuracion::valor('minutos_autorizacion_presencial');
        $this->actingAs($coord)->put(route('ajustes.parametros'), $this->valores())->assertSessionHasNoErrors();
        $this->assertSame(30, (int) Configuracion::valor('intervalo_calendario_minutos'));
        $this->assertEquals($antes, Configuracion::valor('minutos_autorizacion_presencial'));

        $this->put(route('ajustes.parametros'), $this->valores(['intervalo_calendario_minutos' => 7]))->assertSessionHasErrors('intervalo_calendario_minutos');
        $this->put(route('ajustes.parametros'), $this->valores(['horas_autorizacion_remota' => 500]))->assertSessionHasErrors('horas_autorizacion_remota');
        $this->put(route('ajustes.parametros'), $this->valores(['duracion_sesion_minutos' => 29]))->assertSessionHasErrors('duracion_sesion_minutos');
        $this->put(route('ajustes.parametros'), $this->valores(['duracion_sesion_minutos' => 61]))->assertSessionHasErrors('duracion_sesion_minutos');
        $this->put(route('ajustes.parametros'), $this->valores(['duracion_sesion_minutos' => 30]))->assertSessionHasNoErrors();
        $this->put(route('ajustes.parametros'), $this->valores(['duracion_sesion_minutos' => 60]))->assertSessionHasNoErrors();
    }

    public function test_el_plazo_de_las_solicitudes_remotas_usa_el_parametro(): void
    {
        $coord = $this->usuario(['coordinador']);
        $this->actingAs($coord)->put(route('ajustes.parametros'), $this->valores(['horas_autorizacion_remota' => 72]));
        $admin = $this->usuario(['administrativo']);
        $p = $this->paciente($admin);
        $this->actingAs($admin)->post(route('pacientes.identidad', $p), ['campos' => ['nombre' => 'Otra', 'apellido_paterno' => 'Ejemplo', 'fecha_nacimiento' => '2017-05-10'],
            'autorizacion' => ['modo' => 'remota', 'justificacion' => 'Corrección del nombre registrado']]);
        $s = SolicitudAutorizacion::firstOrFail();
        $this->assertEqualsWithDelta(72 * 60, now()->diffInMinutes($s->expira_en), 2);

        // Vencido el plazo, ya no se puede aprobar.
        $this->travel(73)->hours();
        $this->actingAs($coord)->post(route('autorizaciones.aprobar', $s), ['contrasena_seguridad' => self::SEGURIDAD])->assertSessionHasErrors('autorizacion');
        $this->assertSame('expirada', $s->fresh()->estado);
    }
}
