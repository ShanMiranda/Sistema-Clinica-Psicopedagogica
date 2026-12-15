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

    public function test_un_coordinador_asigna_el_rol_de_coordinador_con_su_contrasena_de_seguridad(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);

        $this->actingAs($coord)->put(route('personal.roles', $t), [
            'roles' => [$this->idRol('terapeuta'), $this->idRol('coordinador')], 'contrasena_seguridad' => self::SEGURIDAD,
        ])->assertSessionHasNoErrors();

        $this->assertTrue($t->fresh()->esCoordinador());
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'asignar_coordinador', 'auditable_id' => $t->id, 'usuario_id' => $coord->id]);
    }

    public function test_asignar_coordinador_sin_contrasena_de_seguridad_no_cambia_nada(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);

        $this->actingAs($coord)->put(route('personal.roles', $t), ['roles' => [$this->idRol('terapeuta'), $this->idRol('coordinador')]])
            ->assertSessionHasErrors('contrasena_seguridad');
        $this->actingAs($coord)->put(route('personal.roles', $t), ['roles' => [$this->idRol('terapeuta'), $this->idRol('coordinador')], 'contrasena_seguridad' => 'incorrecta'])
            ->assertSessionHasErrors('contrasena_seguridad');

        $this->assertFalse($t->fresh()->esCoordinador());
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'confirmacion_fallida', 'resultado' => 'fallo']);
    }

    public function test_retirar_el_rol_de_coordinador_tambien_pide_la_contrasena(): void
    {
        $coord = $this->usuario(['coordinador']);
        $otro = $this->usuario(['coordinador']);

        $this->actingAs($coord)->put(route('personal.roles', $otro), ['roles' => [$this->idRol('terapeuta')]])
            ->assertSessionHasErrors('contrasena_seguridad');
        $this->assertTrue($otro->fresh()->esCoordinador());

        $this->actingAs($coord)->put(route('personal.roles', $otro), ['roles' => [$this->idRol('terapeuta')], 'contrasena_seguridad' => self::SEGURIDAD])
            ->assertSessionHasNoErrors();
        $this->assertFalse($otro->fresh()->esCoordinador());
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'retirar_coordinador', 'auditable_id' => $otro->id]);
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

    public function test_aprobar_una_solicitud_como_coordinador_exige_la_contrasena(): void
    {
        $coord = $this->usuario(['coordinador']);
        $this->post('/registro', $this->datosRegistro());
        $s = SolicitudRegistro::firstOrFail();

        $this->actingAs($coord)->post(route('solicitudes.aprobar', $s), ['roles' => [$this->idRol('coordinador')]])
            ->assertSessionHasErrors('contrasena_seguridad');
        $this->assertSame('pendiente', $s->fresh()->estado);

        $this->actingAs($coord)->post(route('solicitudes.aprobar', $s), ['roles' => [$this->idRol('coordinador')], 'contrasena_seguridad' => self::SEGURIDAD])
            ->assertSessionHasNoErrors();
        $this->assertTrue($s->usuario->fresh()->esCoordinador());
    }

    public function test_las_pantallas_no_mencionan_a_la_cuenta_root(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);

        foreach ([route('personal.show', $t), route('personal.create')] as $url) {
            $html = $this->actingAs($coord)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('cuenta Root', $html);
            $this->assertStringNotContainsString('equipo técnico', $html);
            $this->assertStringContainsString('name="contrasena_seguridad"', $html);
        }
        $this->assertSame(0, AuditoriaMovimiento::where('accion', 'asignar_coordinador')->count());
    }
}