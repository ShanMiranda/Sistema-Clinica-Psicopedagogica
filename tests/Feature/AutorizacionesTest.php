<?php

namespace Tests\Feature;

use App\Models\SolicitudAutorizacion;
use App\Services\Auditoria;
use App\Services\Operaciones\CorregirDatosPropios;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AutorizacionesTest extends TestCase
{
    public function test_flujo_remoto_solicitar_aprobar_y_aplicar_una_sola_vez(): void
    {
        $coord = $this->usuario(['coordinador']);
        $admin = $this->usuario(['administrativo']);
        $p = $this->paciente($admin, ['nombre' => 'Mateo', 'apellido_paterno' => 'Sanches']);
        $campos = ['nombre' => 'Mateo', 'apellido_paterno' => 'Sánchez', 'apellido_materno' => null, 'fecha_nacimiento' => '2017-05-10', 'curp' => null];

        $this->actingAs($admin)->post(route('pacientes.identidad', $p), ['campos' => $campos, 'autorizacion' => ['modo' => 'remota', 'justificacion' => 'El apellido se capturó con error.']])
            ->assertRedirect();
        $s = SolicitudAutorizacion::first();
        $this->assertSame('pendiente', $s->estado);
        $this->assertSame('Sanches', $p->fresh()->apellido_paterno);
        $this->assertDatabaseHas('notificaciones', ['usuario_id' => $coord->id, 'tipo' => 'autorizacion.pendiente']);

        // El solicitante no puede aprobarse a sí mismo
        $this->post(route('autorizaciones.aprobar', $s), ['contrasena_seguridad' => self::SEGURIDAD])->assertForbidden();
        $this->actingAs($coord)->post(route('autorizaciones.aprobar', $s), ['contrasena_seguridad' => 'incorrecta'])->assertSessionHasErrors('contrasena_seguridad');
        $this->assertEquals(['nombre' => 'Mateo', 'apellido_paterno' => 'Sanches', 'apellido_materno' => null, 'fecha_nacimiento' => '2017-05-10', 'curp' => null], $s->valores_actuales);
        $this->actingAs($coord)->get(route('autorizaciones.show', $s))->assertOk()->assertSee('Aprobar y aplicar')->assertSee('Valores al solicitar');

        // Decisión 15-A: al aprobar, el cambio se aplica en ese momento (una sola vez) a nombre del solicitante.
        $this->post(route('autorizaciones.aprobar', $s), ['contrasena_seguridad' => self::SEGURIDAD])->assertSessionHasNoErrors();
        $this->assertSame('usada', $s->fresh()->estado);
        $this->assertSame('Sánchez', $p->fresh()->apellido_paterno);
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'correccion_critica', 'usuario_id' => $admin->id, 'solicitud_autorizacion_id' => $s->id]);
        $this->assertDatabaseHas('notificaciones', ['usuario_id' => $admin->id, 'tipo' => 'autorizacion.aprobada']);

        // Ya no puede aprobarse ni aplicarse de nuevo.
        $this->post(route('autorizaciones.aprobar', $s), ['contrasena_seguridad' => self::SEGURIDAD])->assertSessionHasErrors();
        $this->actingAs($admin)->post(route('autorizaciones.ejecutar', $s))->assertSessionHasErrors('autorizacion');
    }

    public function test_no_se_aplica_si_el_registro_cambio_despues_de_la_solicitud(): void
    {
        $coord = $this->usuario(['coordinador']);
        $admin = $this->usuario(['administrativo']);
        $p = $this->paciente($admin, ['nombre' => 'Luis']);
        $this->actingAs($admin)->post(route('pacientes.identidad', $p), ['campos' => ['nombre' => 'Luiz', 'apellido_paterno' => 'Ejemplo', 'fecha_nacimiento' => '2017-05-10'],
            'autorizacion' => ['modo' => 'remota', 'justificacion' => 'Nombre mal escrito en el registro']]);
        $s = SolicitudAutorizacion::first();
        // Otra corrección (presencial) cambia el registro antes de que se decida la solicitud.
        $this->actingAs($coord)->post(route('pacientes.identidad', $p), ['campos' => ['nombre' => 'Luis', 'apellido_paterno' => 'Ejemplar', 'fecha_nacimiento' => '2017-05-10'],
            'autorizacion' => ['modo' => 'presencial', 'justificacion' => 'Corrección del apellido', 'contrasena' => self::SEGURIDAD]])->assertSessionHasNoErrors();

        $this->get(route('autorizaciones.show', $s))->assertSee('El registro cambió desde que se envió esta solicitud');
        $this->post(route('autorizaciones.aprobar', $s), ['contrasena_seguridad' => self::SEGURIDAD])->assertSessionHasErrors('autorizacion');
        $this->assertSame('pendiente', $s->fresh()->estado);
        $this->assertSame('Ejemplar', $p->fresh()->apellido_paterno);
        $this->assertSame('Luis', $p->fresh()->nombre);
    }

    public function test_colaborador_solicita_corregir_sus_propios_datos_desde_mi_perfil(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta'], ['nombre' => 'Mariana']);
        $this->actingAs($t)->get(route('perfil.show'))->assertOk()->assertSee('Solicitar corrección de mis datos');

        $campos = ['nombre' => 'Mariana', 'apellido_paterno' => 'Pruebas', 'apellido_materno' => null, 'correo' => $t->correo, 'curp' => null, 'fecha_nacimiento' => null];
        $this->post(route('perfil.datos.solicitar'), ['campos' => $campos, 'autorizacion' => ['modo' => 'remota', 'justificacion' => 'Mi apellido está mal escrito.']])
            ->assertRedirect(route('perfil.show'));
        $s = SolicitudAutorizacion::where('operacion', 'perfil.corregir_datos')->firstOrFail();
        $this->assertSame('pendiente', $s->estado);
        $this->assertSame('Prueba', $t->fresh()->perfil->apellido_paterno);
        $this->get(route('perfil.show'))->assertSee('Tienes una solicitud de corrección pendiente');

        // Nadie puede pedir la corrección de datos ajenos con esta operación.
        $otro = $this->usuario(['terapeuta']);
        $this->assertThrows(fn () => app(CorregirDatosPropios::class)->validarCarga(['usuario_id' => $t->id, 'campos' => $campos], $otro),
            HttpException::class);

        $this->actingAs($coord)->post(route('autorizaciones.aprobar', $s), ['contrasena_seguridad' => self::SEGURIDAD])->assertSessionHasNoErrors();
        $this->assertSame('Pruebas', $t->fresh()->perfil->apellido_paterno);
        $this->assertSame('usada', $s->fresh()->estado);

        $datosCoordinador = [
            'correo' => $coord->correo,
            'nombre' => $coord->perfil->nombre,
            'apellido_paterno' => 'Actualizado',
            'apellido_materno' => null,
            'curp' => null,
            'fecha_nacimiento' => null,
            'sexo' => null,
            'licenciatura' => null,
            'modalidad' => null,
            'tipo_perfil' => null,
            'areas' => [],
        ];
        $this->actingAs($coord)->withSession(['rol_activo' => 'terapeuta'])->get(route('perfil.show'))->assertOk()
            ->assertSee('Actualizar mis datos')->assertDontSee('name="autorizacion[modo]"', false);
        $this->actingAs($coord)->withSession(['rol_activo' => 'terapeuta'])
            ->post(route('perfil.datos.solicitar'), ['campos' => $datosCoordinador])
            ->assertRedirect(route('perfil.show'))->assertSessionHasNoErrors();
        $this->assertSame('Actualizado', $coord->fresh()->perfil->apellido_paterno);
        $this->assertSame(1, SolicitudAutorizacion::count());
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'correccion_directa', 'usuario_id' => $coord->id]);
    }

    public function test_coordinador_modifica_sus_datos_criticos_desde_personal_sin_autorizacion(): void
    {
        $coord = $this->usuario(['coordinador', 'terapeuta']);

        $this->actingAs($coord)->withSession(['rol_activo' => 'coordinador'])
            ->post(route('personal.identidad', $coord), ['campos' => [
                'correo' => $coord->correo,
                'nombre' => $coord->perfil->nombre,
                'apellido_paterno' => 'Actualizado',
                'apellido_materno' => null,
                'curp' => null,
                'fecha_nacimiento' => null,
            ]])->assertRedirect(route('personal.show', $coord))->assertSessionHasNoErrors();

        $this->assertSame('Actualizado', $coord->fresh()->perfil->apellido_paterno);
        $this->assertSame(0, SolicitudAutorizacion::count());
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'correccion_directa', 'usuario_id' => $coord->id]);
    }

    public function test_coordinador_actualiza_sus_datos_desde_personal_sin_autorizacion(): void
    {
        $coord = $this->usuario(['coordinador', 'terapeuta']);

        $this->actingAs($coord)->withSession(['rol_activo' => 'coordinador'])
            ->post(route('personal.identidad', $coord), ['campos' => [
                'correo' => $coord->correo,
                'nombre' => $coord->perfil->nombre,
                'apellido_paterno' => 'Actualizado',
                'apellido_materno' => null,
                'curp' => null,
                'fecha_nacimiento' => null,
            ]])->assertRedirect(route('personal.show', $coord))->assertSessionHasNoErrors();

        $this->assertSame('Actualizado', $coord->fresh()->perfil->apellido_paterno);
        $this->assertSame(0, SolicitudAutorizacion::count());
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'correccion_directa', 'usuario_id' => $coord->id]);
    }

    public function test_sin_cambios_no_se_crea_solicitud(): void
    {
        $t = $this->usuario(['terapeuta'], ['nombre' => 'Rosa']);
        $campos = ['nombre' => 'Rosa', 'apellido_paterno' => 'Prueba', 'correo' => $t->correo];
        $this->actingAs($t)->post(route('perfil.datos.solicitar'), ['campos' => $campos, 'autorizacion' => ['modo' => 'remota', 'justificacion' => 'Sin cambios reales.']])
            ->assertSessionHas('aviso');
        $this->assertSame(0, SolicitudAutorizacion::count());
    }

    public function test_una_carga_alterada_no_se_aplica(): void
    {
        $this->usuario(['coordinador']);
        $admin = $this->usuario(['administrativo']);
        $p = $this->paciente($admin);
        $this->actingAs($admin)->post(route('pacientes.identidad', $p), ['campos' => ['nombre' => 'Ana', 'apellido_paterno' => 'Uno', 'fecha_nacimiento' => '2017-05-10'], 'autorizacion' => ['modo' => 'remota', 'justificacion' => 'Corrección del nombre registrado']]);
        $s = SolicitudAutorizacion::first();
        $s->update(['estado' => 'aprobada', 'expira_en' => now()->addHour()]);
        DB::table('solicitudes_autorizacion')->where('id', $s->id)->update(['carga' => json_encode(['paciente_id' => $p->id, 'campos' => ['nombre' => 'Otro', 'apellido_paterno' => 'X', 'fecha_nacimiento' => '2010-01-01']])]);
        $this->post(route('autorizaciones.ejecutar', $s))->assertSessionHasErrors('autorizacion');
    }

    public function test_reactivar_cuenta_exige_contrasena_de_seguridad(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta'], ['estado' => 'suspendida']);
        $this->actingAs($coord)->post(route('personal.reactivar', $t), ['autorizacion' => ['modo' => 'presencial', 'contrasena' => self::CLAVE, 'justificacion' => 'Regresa a laborar en la clínica']])
            ->assertSessionHasErrors('autorizacion.contrasena');
        $this->post(route('personal.reactivar', $t), ['autorizacion' => ['modo' => 'presencial', 'contrasena' => self::SEGURIDAD, 'justificacion' => 'Regresa a laborar en la clínica']])
            ->assertSessionHasNoErrors();
        $this->assertSame('activa', $t->fresh()->estado);
    }

    public function test_suspender_cuenta_cierra_sesiones_y_notifica(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $t->id, 'payload' => 'x', 'last_activity' => time()]);
        $this->actingAs($coord)->post(route('personal.suspender', $t), ['motivo' => 'Dejó de laborar en la clínica'])->assertSessionHasNoErrors();
        $this->assertSame('suspendida', $t->fresh()->estado);
        $this->assertDatabaseMissing('sessions', ['user_id' => $t->id]);
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'suspender', 'auditable_id' => $t->id]);
    }

    public function test_baja_de_expediente_cancela_citas_futuras(): void
    {
        $coord = $this->usuario(['coordinador']);
        $admin = $this->usuario(['administrativo']);
        $p = $this->paciente($admin);
        $c = $this->cita($admin, $p, $this->usuario(['terapeuta']));
        $this->actingAs($coord)->post(route('pacientes.estado', $p), ['estado' => 'baja', 'motivo' => 'Concluyó su tratamiento', 'autorizacion' => ['modo' => 'presencial', 'contrasena' => self::SEGURIDAD, 'justificacion' => 'Alta terapéutica confirmada']])
            ->assertSessionHasNoErrors();
        $this->assertSoftDeleted('pacientes', ['id' => $p->id]);
        $this->assertSame('cancelada', $c->fresh()->estado);
    }

    public function test_auditoria_es_inmutable(): void
    {
        $this->actingAs($this->usuario(['coordinador']))->get('/panel');
        Auditoria::registrar('prueba', 'pruebas', 'Movimiento de prueba');
        $this->expectException(QueryException::class);
        DB::table('auditoria_movimientos')->delete();
    }
}
