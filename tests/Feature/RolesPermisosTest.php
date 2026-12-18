<?php

namespace Tests\Feature;

use App\Models\Rol;
use Tests\TestCase;

class RolesPermisosTest extends TestCase
{
    public function test_usuario_con_varios_roles_acumula_permisos(): void
    {
        $julio = $this->usuario(['titular', 'administrativo', 'terapeuta']);
        $this->assertTrue($julio->tienePermiso('citas.agendar'));      // de Administrativo
        $this->assertTrue($julio->tienePermiso('bitacora.registrar')); // de Titular / Terapeuta
        $this->assertFalse($julio->tienePermiso('auditoria.ver'));     // solo Coordinador
    }

    public function test_panel_y_navegacion_respetan_el_rol_activo_sin_reducir_permisos(): void
    {
        $usuario = $this->usuario(['coordinador', 'administrativo', 'terapeuta']);

        $this->actingAs($usuario)->withSession(['rol_activo' => 'coordinador'])
            ->get(route('panel'))
            ->assertOk()
            ->assertSee('Coordinación')
            ->assertSee('Personal')
            ->assertDontSee('Mi práctica clínica');

        $this->from(route('personal.index'))->post(route('contexto.cambiar'), ['rol' => 'terapeuta'])
            ->assertRedirect(route('panel'))
            ->assertSessionHas('rol_activo', 'terapeuta');

        $this->get(route('panel'))
            ->assertOk()
            ->assertSee('Mi práctica clínica')
            ->assertDontSee('Personal')
            ->assertDontSee('Coordinación');

        $this->assertTrue($usuario->fresh()->tienePermiso('personal.ver'));
        $this->assertFalse($usuario->fresh()->tienePermisoEnRol('personal.ver'));
        $this->get(route('personal.index'))->assertOk();
    }

    public function test_solo_el_coordinador_asigna_roles_y_queda_auditado(): void
    {
        $coord = $this->usuario(['coordinador']);
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['titular']);
        $ids = Rol::whereIn('clave', ['titular', 'administrativo', 'terapeuta'])->pluck('id')->all();

        $this->actingAs($admin)->put(route('personal.roles', $t), ['roles' => $ids])->assertForbidden();
        $this->actingAs($coord)->put(route('personal.roles', $t), ['roles' => $ids])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(['titular', 'administrativo', 'terapeuta'], $t->fresh()->roles->pluck('clave')->all());
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'asignar_roles', 'auditable_id' => $t->id]);
    }

    public function test_no_se_retira_el_rol_al_ultimo_coordinador(): void
    {
        $coord = $this->usuario(['coordinador']);
        $this->actingAs($coord)->put(route('personal.roles', $coord), ['roles' => [Rol::where('clave', 'terapeuta')->value('id')]])
            ->assertSessionHasErrors('roles');
        $this->assertTrue($coord->fresh()->esCoordinador());
    }

    public function test_administrativo_no_accede_a_informacion_clinica(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $p = $this->paciente($admin);
        $c = $this->cita($admin, $p, $t);

        $this->actingAs($admin)->get(route('pacientes.show', $p))->assertOk();
        $this->actingAs($admin)->get(route('pacientes.seguimiento', $p))->assertForbidden();
        $this->actingAs($admin)->get(route('bitacoras.show', $c))->assertForbidden();
        $this->actingAs($admin)->get(route('cuestionarios.create', $p))->assertForbidden();
        $this->actingAs($admin)->get(route('evaluaciones.create', $p))->assertForbidden();
        $this->actingAs($admin)->get('/auditoria')->assertForbidden();
        $this->actingAs($admin)->get('/personal')->assertForbidden();
    }

    public function test_terapeuta_solo_ve_pacientes_asignados(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t1 = $this->usuario(['terapeuta']);
        $t2 = $this->usuario(['terapeuta']);
        $p = $this->paciente($admin);
        $this->cita($admin, $p, $t1);

        $this->actingAs($t1)->get(route('pacientes.show', $p))->assertOk();
        $this->actingAs($t1)->get(route('pacientes.seguimiento', $p))->assertOk();
        $this->actingAs($t2)->get(route('pacientes.show', $p))->assertForbidden();
        $this->actingAs($t2)->get(route('pacientes.seguimiento', $p))->assertForbidden();
    }

    public function test_ocultar_botones_no_basta_el_backend_rechaza(): void
    {
        $titular = $this->usuario(['titular']);
        $admin = $this->usuario(['administrativo']);
        $p = $this->paciente($admin);
        $this->actingAs($titular)->postJson(route('citas.store'), [
            'paciente_id' => $p->id, 'area_clinica_id' => $this->area(), 'fecha' => now()->addDay()->toDateString(),
            'hora_inicio' => '10:00', 'hora_fin' => '11:00', 'responsable_id' => $titular->id,
        ])->assertForbidden();
    }
}