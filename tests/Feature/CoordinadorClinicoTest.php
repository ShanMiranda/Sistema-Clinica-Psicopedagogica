<?php

namespace Tests\Feature;

use App\Models\AsignacionPaciente;
use App\Services\Agenda;
use Tests\TestCase;

class CoordinadorClinicoTest extends TestCase
{
    public function test_el_login_siempre_lleva_al_panel_aunque_hubiera_una_url_pendiente(): void
    {
        $u = $this->usuario(['terapeuta'], ['correo' => 'ana@prueba.mx']);
        $this->get(route('pacientes.index'))->assertRedirect(route('login'));

        $this->post(route('login.store'), ['correo' => 'ana@prueba.mx', 'contrasena' => self::CLAVE])
            ->assertRedirect(route('panel'));
        $this->assertAuthenticatedAs($u);
    }

    public function test_el_coordinador_aparece_como_especialista_y_puede_ser_responsable(): void
    {
        $coord = $this->usuario(['coordinador']);
        $admin = $this->usuario(['administrativo']);

        $this->assertTrue($coord->puedeSerResponsable());
        $this->assertTrue($coord->tienePracticaClinica());
        $this->assertFalse($admin->tienePracticaClinica());
        $this->assertTrue(app(Agenda::class)->especialistas()->contains('id', $coord->id));
        $this->assertFalse(app(Agenda::class)->especialistas()->contains('id', $admin->id));

        $cita = $this->cita($admin, $this->paciente($admin), $coord);
        $this->assertSame($coord->id, $cita->idResponsable());
        // Al ser responsable de la cita, queda asignado al paciente.
        $this->assertTrue(AsignacionPaciente::where('usuario_id', $coord->id)->where('paciente_id', $cita->paciente_id)->where('estado', 'activa')->exists());
    }

    public function test_el_coordinador_responsable_registra_la_bitacora(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $coord = $this->usuario(['coordinador']);
        $admin = $this->usuario(['administrativo']);
        $cita = $this->cita($admin, $this->paciente($admin), $coord, null, now()->subHours(2), historica: true);

        $this->actingAs($coord)->post(route('bitacoras.store', $cita), [
            'accion' => 'registrar', 'confirmar_asistencia' => 1,
            'objetivo' => 'Objetivo', 'descripcion_actividad' => 'Actividad', 'observaciones' => 'Observaciones',
            'hora_inicio' => $cita->inicia_en->format('H:i'), 'hora_termino' => $cita->termina_en->format('H:i'),
        ])->assertRedirect(route('bitacoras.show', $cita));
        $this->assertSame('completada', $cita->fresh()->estado);

        // Un coordinador que NO es responsable de la cita no registra su bitácora.
        $otro = $this->usuario(['coordinador']);
        $cita2 = $this->cita($admin, $this->paciente($admin), $this->usuario(['terapeuta']), null, now()->subHours(3), historica: true);
        $this->actingAs($otro)->get(route('bitacoras.show', $cita2))->assertOk()->assertDontSee('Registrar bitácora');
        $this->actingAs($otro)->post(route('bitacoras.store', $cita2), ['accion' => 'borrador', 'objetivo' => 'x'])->assertForbidden();
    }

    public function test_el_coordinador_que_registra_un_paciente_no_se_autoasigna(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);
        $p1 = $this->paciente($coord);
        $p2 = $this->paciente($t);

        $this->assertFalse(AsignacionPaciente::where('usuario_id', $coord->id)->where('paciente_id', $p1->id)->exists());
        $this->assertTrue(AsignacionPaciente::where('usuario_id', $t->id)->where('paciente_id', $p2->id)->exists());
    }

    public function test_mis_pacientes_asignados_cuenta_solo_asignaciones_activas_propias(): void
    {
        $coord = $this->usuario(['coordinador']);
        $admin = $this->usuario(['administrativo']);
        $propio = $this->paciente($admin);
        $this->paciente($admin);
        $this->paciente($admin);
        $this->cita($admin, $propio, $coord);
        $this->assertSame(1, $coord->pacientesAsignadosActivos());

        $this->actingAs($coord)->get(route('panel'))->assertOk()
            ->assertSee('Coordinación')->assertSee('Mi práctica clínica')->assertSee('Mis pacientes asignados');
        $this->actingAs($coord)->get(route('pacientes.index', ['asignados' => 1]))->assertOk()
            ->assertSee($propio->nombre)->assertSee('1 pacientes');

        AsignacionPaciente::where('usuario_id', $coord->id)->update(['estado' => 'finalizada', 'finalizado_en' => now()]);
        $this->assertSame(0, $coord->fresh()->pacientesAsignadosActivos());
    }

    public function test_el_administrativo_no_ve_mi_practica_clinica_ni_historial_de_citas(): void
    {
        $admin = $this->usuario(['administrativo']);
        $this->actingAs($admin)->get(route('panel'))->assertOk()
            ->assertSee('Agenda de la clínica')->assertDontSee('Mi práctica clínica')->assertDontSee('Mis pacientes asignados');
        $this->assertFalse($admin->tienePermiso('citas.asistencia'));
        $this->assertTrue($admin->tienePermiso('citas.agendar'));
        $this->assertTrue($admin->tienePermiso('reportes.mensual'));
    }

    public function test_la_barra_agrupa_mi_practica_solo_para_quien_coordina_y_atiende(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);
        $this->actingAs($coord)->get(route('panel'))->assertSee('aria-label="Mi práctica clínica"', false)->assertSee('Mi agenda');
        $this->actingAs($t)->get(route('panel'))->assertDontSee('aria-label="Mi práctica clínica"', false)->assertDontSee('aria-label="Coordinación"', false);
    }
}
