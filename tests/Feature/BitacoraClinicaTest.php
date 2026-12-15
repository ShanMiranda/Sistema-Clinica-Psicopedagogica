<?php

namespace Tests\Feature;

use App\Models\BitacoraClinica;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BitacoraClinicaTest extends TestCase
{
    private array $campos = [
        'objetivo' => 'Trabajar conciencia fonológica', 'descripcion_actividad' => 'Juego de rimas y segmentación',
        'observaciones' => 'Buena participación', 'hora_inicio' => '10:05', 'hora_termino' => '10:55',
    ];

    private function escenario(): array
    {
        // Hora fija: una cita de una hora creada «hace unas horas» no debe cruzar la medianoche.
        $this->travelTo(now()->setTime(12, 0));
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $co = $this->usuario(['co_terapeuta']);
        $p = $this->paciente($admin);
        $c = $this->cita($admin, $p, $t, $co, now()->subHours(2), historica: true);

        return [$admin, $t, $co, $p, $c];
    }

    public function test_responsable_registra_bitacora_con_evidencia_y_la_cita_se_completa(): void
    {
        Storage::fake('local');
        [, $t, , $p, $c] = $this->escenario();
        // Quien es responsable registra: el propio terapeuta confirma la asistencia.
        $this->actingAs($t)->post(route('citas.asistencia', $c), ['asistio' => 1])->assertSessionHasNoErrors();

        $this->actingAs($t)->post(route('bitacoras.store', $c), $this->campos + ['accion' => 'registrar', 'evidencias' => [$this->imagenPng()]])
            ->assertRedirect(route('bitacoras.show', $c));

        $c->refresh();
        $this->assertSame('completada', $c->estado);
        $this->assertTrue($c->bitacora->estaRegistrada());
        $this->assertTrue($c->bitacora->tiene_evidencia);
        $this->actingAs($t)->get(route('pacientes.seguimiento', $p))->assertOk()->assertSee('Trabajar Conciencia Fonológica');
    }

    public function test_no_se_registra_sin_los_cinco_campos_obligatorios(): void
    {
        [, $t, , , $c] = $this->escenario();
        $this->actingAs($t)->post(route('bitacoras.store', $c), ['accion' => 'registrar', 'objetivo' => 'x'])
            ->assertSessionHasErrors(['descripcion_actividad', 'observaciones', 'hora_inicio', 'hora_termino']);
        // Borrador sí admite campos incompletos, pero no completa la cita.
        $this->post(route('bitacoras.store', $c), ['accion' => 'borrador', 'objetivo' => 'x'])->assertSessionHasNoErrors();
        $this->assertNotSame('completada', $c->fresh()->estado);
    }

    public function test_sin_asistencia_el_responsable_debe_confirmarla(): void
    {
        [, $t, , , $c] = $this->escenario();
        $this->actingAs($t)->post(route('bitacoras.store', $c), $this->campos + ['accion' => 'registrar'])->assertSessionHasErrors('confirmar_asistencia');
        $this->post(route('bitacoras.store', $c), $this->campos + ['accion' => 'registrar', 'confirmar_asistencia' => 1])->assertSessionHasNoErrors();
        $this->assertSame('completada', $c->fresh()->estado);
    }

    public function test_la_bd_impide_completar_una_cita_sin_bitacora(): void
    {
        [, $t, , , $c] = $this->escenario();
        $this->actingAs($t)->post(route('citas.asistencia', $c), ['asistio' => 1]);
        $this->assertSame('en_curso', $c->fresh()->estado);
        $this->expectException(QueryException::class);
        DB::table('citas')->where('id', $c->id)->update(['estado' => 'completada']);
    }

    public function test_coterapeuta_observa_pero_no_registra_la_bitacora(): void
    {
        [, , $co, , $c] = $this->escenario();
        $this->actingAs($co)->post(route('bitacoras.store', $c), $this->campos + ['accion' => 'registrar'])->assertForbidden();
        $this->post(route('bitacoras.observar', $c), ['contenido' => 'Mostró frustración en la segunda actividad.'])->assertSessionHasNoErrors();
        $this->get(route('bitacoras.show', $c))->assertOk()->assertSee('Mostró Frustración');
    }

    public function test_administrativo_no_ve_la_bitacora(): void
    {
        [$admin, , , , $c] = $this->escenario();
        $this->actingAs($admin)->get(route('bitacoras.show', $c))->assertForbidden();
    }

    public function test_correccion_dentro_de_plazo_conserva_la_version_anterior(): void
    {
        [, $t, , , $c] = $this->escenario();
        $this->actingAs($t)->post(route('bitacoras.store', $c), $this->campos + ['accion' => 'registrar', 'confirmar_asistencia' => 1]);
        $this->post(route('bitacoras.corregir.guardar', $c), array_merge($this->campos, ['observaciones' => 'Participación muy buena; corrijo redacción', 'justificacion_correccion' => 'Error de redacción en observaciones']))
            ->assertSessionHasNoErrors();

        $b = $c->bitacora()->first();
        $this->assertSame(2, $b->version);
        $this->assertDatabaseHas('versiones_bitacora', ['bitacora_clinica_id' => $b->id, 'version' => 1, 'observaciones' => 'Buena Participación']);
        $this->expectException(QueryException::class);
        DB::table('versiones_bitacora')->update(['observaciones' => 'alterado']);
    }

    public function test_correccion_fuera_de_plazo_requiere_contrasena_del_coordinador(): void
    {
        [, $t, , , $c] = $this->escenario();
        $coord = $this->usuario(['coordinador'], ['correo' => 'coord@prueba.mx']);
        $this->actingAs($t)->post(route('bitacoras.store', $c), $this->campos + ['accion' => 'registrar', 'confirmar_asistencia' => 1]);
        BitacoraClinica::query()->update(['registrada_en' => now()->subDays(5)]);
        $datos = array_merge($this->campos, ['objetivo' => 'Objetivo corregido', 'justificacion_correccion' => 'Se capturó el objetivo de otra sesión']);

        // Sin autorización
        $this->post(route('bitacoras.corregir.guardar', $c), $datos)->assertSessionHasErrors('autorizacion.modo');
        // Contraseña incorrecta
        $this->post(route('bitacoras.corregir.guardar', $c), $datos + ['autorizacion' => ['modo' => 'presencial', 'correo' => 'coord@prueba.mx', 'contrasena' => 'mala', 'justificacion' => 'Autorizo la corrección solicitada']])
            ->assertSessionHasErrors('autorizacion.contrasena');
        $this->assertSame(1, $c->bitacora()->first()->version);
        // Correcta (verificada en el servidor)
        $this->post(route('bitacoras.corregir.guardar', $c), $datos + ['autorizacion' => ['modo' => 'presencial', 'correo' => 'coord@prueba.mx', 'contrasena' => self::SEGURIDAD, 'justificacion' => 'Autorizo la corrección solicitada']])
            ->assertSessionHasNoErrors();
        $this->assertSame('Objetivo Corregido', $c->bitacora()->first()->objetivo);
        $this->assertDatabaseHas('solicitudes_autorizacion', ['operacion' => 'bitacora.corregir_fuera_plazo', 'estado' => 'usada', 'decidida_por' => $coord->id]);
        $this->assertDatabaseHas('auditoria_movimientos', ['modulo' => 'bitacora', 'accion' => 'corregir']);
    }
}
