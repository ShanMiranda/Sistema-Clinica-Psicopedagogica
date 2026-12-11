<?php

namespace Tests\Feature;

use App\Models\ObservacionSesion;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;


class ObservacionesCoterapeutaTest extends TestCase
{
    public function test_sin_coterapeuta_no_se_ofrece_ni_se_acepta_observar(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $cita = $this->cita($admin, $this->paciente($admin), $t);

        $this->actingAs($t)->get(route('bitacoras.show', $cita))->assertOk()
            ->assertDontSee('Observaciones de la sesión')
            ->assertDontSee('Agregar observación');
        $this->actingAs($t)->post(route('bitacoras.observar', $cita), ['contenido' => 'Observación'])->assertForbidden();
        $this->assertSame(0, ObservacionSesion::count());
    }

    public function test_con_coterapeuta_el_co_terapeuta_observa(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $co = $this->usuario(['co_terapeuta']);
        $cita = $this->cita($admin, $this->paciente($admin), $t, $co);

        $this->actingAs($co)->get(route('bitacoras.show', $cita))->assertOk()
            ->assertSee('Observaciones de la sesión')
            ->assertSee('Agregar observación');
        $this->actingAs($co)->post(route('bitacoras.observar', $cita), ['contenido' => 'Observación de la sesión'])->assertRedirect();
        $this->assertSame(1, ObservacionSesion::count());
    }

    public function test_los_avisos_obsoletos_ya_no_aparecen(): void
    {
        $admin = $this->usuario(['administrativo']);
        $cita = $this->cita($admin, $this->paciente($admin), $this->usuario(['terapeuta']));

        $this->actingAs($admin)->get(route('citas.show', $cita))->assertOk()->assertDontSee('RN08');
        Auth::logout();
        $this->get(route('registro'))->assertOk()->assertDontSee('los archivos adjuntos no se conservan');
    }
}