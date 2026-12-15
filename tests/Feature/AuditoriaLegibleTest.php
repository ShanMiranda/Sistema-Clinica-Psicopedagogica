<?php

namespace Tests\Feature;

use App\Models\AuditoriaMovimiento;
use App\Support\EtiquetasAuditoria;
use Tests\TestCase;

/** Entrega 7: auditoría legible (etiquetas, antes → después) y pestaña de accesos separada. */
class AuditoriaLegibleTest extends TestCase
{
    public function test_movimientos_y_accesos_se_muestran_en_vistas_separadas(): void
    {
        $coord = $this->usuario(['coordinador'], ['correo' => 'coord@prueba.mx']);
        $this->post(route('login.store'), ['correo' => 'coord@prueba.mx', 'contrasena' => self::CLAVE]);
        $this->actingAs($coord);
        $p = $this->paciente($coord, ['nombre' => 'Valeria']);

        $this->get(route('auditoria.index'))->assertOk()
            ->assertSee('Registro del paciente')->assertDontSee('>Inicio de sesión<', false)->assertSee('Pacientes');
        $this->get(route('auditoria.index', ['vista' => 'accesos']))->assertOk()
            ->assertSee('Inicio de sesión')->assertDontSee('Registro del paciente');
    }

    public function test_los_cambios_legibles_se_exponen_en_la_tabla_de_auditoria(): void
    {
        $coord = $this->usuario(['coordinador']);
        $p = $this->paciente($coord, ['nombre' => 'Valeria', 'apellido_paterno' => 'Sanches']);
        $this->actingAs($coord)->post(route('pacientes.identidad', $p), [
            'campos' => ['nombre' => 'Valeria', 'apellido_paterno' => 'Sánchez', 'fecha_nacimiento' => '2017-05-10'],
            'autorizacion' => ['modo' => 'presencial', 'justificacion' => 'Apellido mal capturado', 'contrasena' => self::SEGURIDAD],
        ])->assertSessionHasNoErrors();

        $m = AuditoriaMovimiento::where('accion', 'correccion_critica')->firstOrFail();
        $cambios = collect(EtiquetasAuditoria::cambios($m))->keyBy('campo');
        $this->assertSame('Sanches', $cambios['Apellido paterno']['antes']);
        $this->assertSame('Sánchez', $cambios['Apellido paterno']['despues']);

        $this->get(route('auditoria.index', ['modulo' => 'pacientes']))->assertOk()
            ->assertSee('Corrección autorizada')->assertSee('>Detalle<', false)
            ->assertSee('Apellido paterno')->assertSee('Apellido mal capturado');
    }

    public function test_los_detalles_tecnicos_no_se_incluyen_en_los_cambios_visibles(): void
    {
        $movimiento = new AuditoriaMovimiento([
            'modulo' => 'sistema',
            'valores_nuevos' => [
                'nombre' => 'Valeria',
                'auditable_tipo' => 'App\\Models\\Paciente',
                'sql' => 'SELECT * FROM pacientes',
                'bytes' => 2048,
            ],
        ]);

        $cambios = EtiquetasAuditoria::cambios($movimiento);

        $this->assertSame(['Nombre'], array_column($cambios, 'campo'));
        $this->assertTrue(EtiquetasAuditoria::esDetalleTecnico('SQLSTATE[HY000]: database connection failed'));
        $this->assertTrue(EtiquetasAuditoria::esDetalleTecnico('App\\Models\\Paciente'));
        $this->assertTrue(EtiquetasAuditoria::esDetalleTecnico('SELECT * FROM pacientes'));
        $this->assertFalse(EtiquetasAuditoria::esDetalleTecnico('Apellido mal capturado'));
    }

    public function test_formato_de_valores(): void
    {
        $this->assertSame('Sí', EtiquetasAuditoria::valor('asistio', true));
        $this->assertSame('—', EtiquetasAuditoria::valor('curp', null));
        $this->assertSame('Inasistencia', EtiquetasAuditoria::valor('estado', 'inasistencia', 'citas'));
        $this->assertSame('10/05/2017', EtiquetasAuditoria::valor('fecha_nacimiento', '2017-05-10'));
        $this->assertSame('Chrome · Windows', EtiquetasAuditoria::dispositivo('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120 Safari/537.36'));
    }
}