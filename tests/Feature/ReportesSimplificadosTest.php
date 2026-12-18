<?php

namespace Tests\Feature;

use Tests\TestCase;

class ReportesSimplificadosTest extends TestCase
{
    public function test_el_plan_de_citas_ya_no_existe(): void
    {
        $admin = $this->usuario(['administrativo']);
        $this->actingAs($admin)->get('/reportes/plan-de-citas.pdf')->assertNotFound();
        $this->actingAs($admin)->get(route('reportes.index'))->assertOk()->assertDontSee('Plan de citas');
    }

    public function test_el_mes_se_carga_al_cambiarlo_y_el_informe_sigue_disponible(): void
    {
        $admin = $this->usuario(['administrativo']);
        $html = $this->actingAs($admin)->get(route('reportes.index', ['mes' => '2026-10']))->assertOk()->getContent();

        $this->assertStringContainsString('data-enviar-al-cambiar', $html);
        $this->assertStringContainsString('<noscript><button class="btn-suave" type="submit">Mostrar mes</button></noscript>', $html);
        $this->assertStringContainsString('Informe del mes (PDF)', $html);

        $js = file_get_contents(public_path('js/app.js'));
        $this->assertStringContainsString("querySelectorAll('[data-enviar-al-cambiar]')", $js);
        $this->assertStringNotContainsString('select[data-enviar-al-cambiar]', $js);

        $pdf = $this->actingAs($admin)->get(route('reportes.pdf', ['mes' => '2026-10']))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }
}
