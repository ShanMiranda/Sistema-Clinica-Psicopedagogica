<?php

namespace Tests\Feature;

use App\Models\AuditoriaMovimiento;
use App\Models\Rol;
use App\Models\SolicitudRegistro;
use Tests\TestCase;


class CoordinadorRolTest extends TestCase
{
    private function idRol(string $clave): int
    {
        return Rol::where('clave', $clave)->value('id');
    }

    public function test_un_coordinador_no_puede_asignar_el_rol_de_coordinador(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);

        $this->actingAs($coord)->put(route('personal.roles', $t), [
            'roles' => [$this->idRol('terapeuta'), $this->idRol('coordinador')], 'contrasena_seguridad' => self::SEGURIDAD,
        ])->assertSessionHasErrors('roles');

        $this->actingAs($coord)->put(route('personal.roles', $t), ['roles' => [$this->idRol('terapeuta'), $this->idRol('coordinador')]])
            ->assertSessionHasErrors('roles');

        $this->assertFalse($t->fresh()->esCoordinador());
    }

    public function test_un_coordinador_no_puede_retirar_el_rol_de_coordinador(): void
    {
        $coord = $this->usuario(['coordinador']);
        $otro = $this->usuario(['coordinador']);

        $html = $this->actingAs($coord)->get(route('personal.show', $otro))->assertOk()->getContent();
        $this->assertStringContainsString('name="roles[]" value="'.$this->idRol('coordinador').'"', $html);
        $this->assertStringContainsString('Solo Root puede asignarlo o retirarlo.', $html);

        $this->actingAs($coord)->put(route('personal.roles', $otro), ['roles' => [$this->idRol('terapeuta')]])
            ->assertSessionHasErrors('roles');
        $this->assertTrue($otro->fresh()->esCoordinador());
        $this->assertFalse($otro->fresh()->tieneRol('terapeuta'));
    }

    public function test_cambiar_otros_roles_no_pide_la_contrasena(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);

        $this->actingAs($coord)->put(route('personal.roles', $t), ['roles' => [$this->idRol('titular')]])->assertSessionHasNoErrors();
        $this->assertTrue($t->fresh()->tieneRol('titular'));
    }

    public function test_el_ultimo_coordinador_no_se_retira_aunque_confirme(): void
    {
        $coord = $this->usuario(['coordinador']);

        $this->actingAs($coord)->put(route('personal.roles', $coord), ['roles' => [$this->idRol('terapeuta')], 'contrasena_seguridad' => self::SEGURIDAD])
            ->assertSessionHasErrors('roles');
        $this->assertTrue($coord->fresh()->esCoordinador());
    }

    public function test_al_aprobar_una_solicitud_el_coordinador_no_puede_asignar_su_rol(): void
    {
        $coord = $this->usuario(['coordinador']);
        $this->post('/registro', $this->datosRegistro());
        $s = SolicitudRegistro::firstOrFail();

        $html = $this->actingAs($coord)->get(route('solicitudes.show', $s))->assertOk()->getContent();
        $this->assertStringNotContainsString('value="'.$this->idRol('coordinador').'"', $html);

        $this->actingAs($coord)->post(route('solicitudes.aprobar', $s), ['roles' => [$this->idRol('coordinador')]])
            ->assertSessionHasErrors('roles.0');
        $this->assertSame('pendiente', $s->fresh()->estado);

        $this->actingAs($coord)->post(route('solicitudes.aprobar', $s), ['roles' => [$this->idRol('terapeuta')]])
            ->assertSessionHasNoErrors();
        $this->assertTrue($s->usuario->fresh()->tieneRol('terapeuta'));
        $this->assertFalse($s->usuario->fresh()->esCoordinador());
    }

    public function test_las_pantallas_no_mencionan_a_la_cuenta_root(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);

        foreach ([route('personal.show', $t), route('personal.create')] as $url) {
            $html = $this->actingAs($coord)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('cuenta Root', $html);
            $this->assertStringNotContainsString('equipo técnico', $html);
            $this->assertStringNotContainsString('name="contrasena_seguridad"', $html);
            $this->assertStringNotContainsString('value="'.$this->idRol('coordinador').'"', $html);
        }
        $this->assertSame(0, AuditoriaMovimiento::where('accion', 'asignar_coordinador')->count());
    }
}