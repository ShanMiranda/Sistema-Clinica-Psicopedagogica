<?php

namespace Tests\Feature;

use Tests\TestCase;

class FuncionesPsicopedagogicasOcultasTest extends TestCase
{
    public function test_el_panel_conserva_los_modulos_principales_y_oculta_las_funciones_retiradas(): void
    {
        $coordinador = $this->usuario(['coordinador']);

        $this->get(route('login'))->assertOk();

        $this->actingAs($coordinador)->get(route('panel'))->assertOk()
            ->assertSee('Calendario')
            ->assertSee('Pacientes')
            ->assertSee('Personal')
            ->assertSee('Reportes')
            ->assertDontSee('Pruebas')
            ->assertDontSee('Bitácora')
            ->assertDontSee('Cuestionario')
            ->assertDontSee('Evaluación')
            ->assertDontSee('Diagnóstico')
            ->assertDontSee('Plan de intervención');

        $this->get(route('pacientes.index'))->assertOk()
            ->assertDontSee('Cuestionario')
            ->assertDontSee('Plan de intervención');

        $paciente = $this->paciente($coordinador);
        $this->get(route('pacientes.show', [$paciente, 'pestana' => 'plan']))->assertOk()
            ->assertDontSee('Plan de intervención')
            ->assertDontSee('Evaluaciones')
            ->assertDontSee('Cuestionario inicial');
    }

    public function test_las_pantallas_retiradas_no_muestran_su_interfaz_ni_al_abrirlas_directamente(): void
    {
        $coordinador = $this->usuario(['coordinador']);

        $this->actingAs($coordinador)->get(route('pruebas.index'))->assertOk()
            ->assertSee('Apartado no disponible')
            ->assertDontSee('Instrumentos de evaluación');
    }

    public function test_el_modulo_de_reportes_permanece_disponible(): void
    {
        $coordinador = $this->usuario(['coordinador']);

        $this->actingAs($coordinador)->get(route('reportes.index'))->assertOk()
            ->assertSee('Citas del mes')
            ->assertSee('Terapeutas participantes');
    }
}
