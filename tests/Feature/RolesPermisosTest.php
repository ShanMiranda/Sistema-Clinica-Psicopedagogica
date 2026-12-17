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

    public function test_cambiar_rol_aplica_sus_permisos_y_regresa_al_panel(): void
    {
        $usuario = $this->usuario(['coordinador', 'terapeuta']);
        $this->assertTrue($usuario->tieneRol('terapeuta'));

        $respuesta = $this->actingAs($usuario)->withSession(['rol_activo' => 'coordinador'])
            ->post(route('contexto.cambiar'), ['rol' => 'terapeuta'])
            ->assertRedirect(route('panel'));

        $respuesta->assertSessionHas('rol_activo', 'terapeuta');
        $usuario->refresh();
        $this->assertTrue($usuario->tienePermiso('bitacora.registrar'));
        $this->assertFalse($usuario->tienePermiso('personal.ver'));
        $this->assertTrue($usuario->tienePracticaClinica());
        $this->get(route('panel'))->assertOk()->assertSee('Resumen según el rol activo: Terapeuta');
        $this->get(route('personal.index'))->assertForbidden();
    }

    public function test_panel_muestra_resumenes_separados_en_pestanas_para_roles_combinados(): void
    {
        $usuario = $this->usuario(['coordinador', 'terapeuta']);
        $respuesta = $this->actingAs($usuario)->withSession(['rol_activo' => 'coordinador'])
            ->get(route('panel'))->assertOk()
            ->assertSee('aria-label="Resumen por rol"', false)
            ->assertSee('aria-label="Resumen de Coordinador"', false)
            ->assertSee('aria-label="Resumen de Terapeuta"', false)
            ->assertSee('Especialistas activos')
            ->assertSee('Mis citas de hoy');

        $this->assertSame(2, substr_count($respuesta->getContent(), 'role="tab"'));
        $this->assertStringNotContainsString('aria-label="Mi práctica clínica"', $respuesta->getContent());

        $this->actingAs($usuario)->post(route('contexto.cambiar'), ['rol' => 'terapeuta'])->assertRedirect(route('panel'));
        $this->get(route('panel'))->assertOk()
            ->assertSee('Resumen según el rol activo: Terapeuta')
            ->assertSee('aria-label="Mi práctica clínica"', false);
    }

    public function test_panel_no_muestra_la_pestana_de_pruebas_a_ningun_rol(): void
    {
        foreach (['coordinador', 'administrativo', 'titular', 'terapeuta', 'co_terapeuta'] as $rol) {
            $usuario = $this->usuario([$rol]);
            $this->actingAs($usuario)->get(route('panel'))->assertOk()->assertDontSee('Pruebas');
        }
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
