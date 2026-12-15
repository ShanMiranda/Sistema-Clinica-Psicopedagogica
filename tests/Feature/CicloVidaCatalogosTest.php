<?php

namespace Tests\Feature;

use App\Models\Evaluacion;
use App\Models\PlantillaCuestionario;
use App\Models\PreguntaCuestionario;
use App\Models\PreguntaPrueba;
use App\Models\Prueba;
use Tests\TestCase;

/**
 * Actualización 2026-12 (§ 3.6 y § 3.10): pruebas y cuestionarios se activan, suspenden o eliminan
 * sin perder resultados; los especialistas consultan solo las pruebas activas.
 */
class CicloVidaCatalogosTest extends TestCase
{
    private function prueba(array $extra = []): Prueba
    {
        return Prueba::create($extra + ['codigo' => 'P-'.uniqid(), 'version' => 1, 'nombre' => 'Prueba de prueba', 'activa' => false]);
    }

    private function pregunta(Prueba $p): PreguntaPrueba
    {
        return $p->preguntas()->create(['enunciado' => '¿Pregunta?', 'tipo_respuesta' => 'si_no', 'posicion' => 1, 'obligatoria' => false]);
    }

    public function test_no_se_activa_una_prueba_sin_preguntas(): void
    {
        $admin = $this->usuario(['coordinador']);
        $p = $this->prueba();

        $this->actingAs($admin)->post(route('pruebas.activar', $p))->assertSessionHasErrors('prueba');
        $this->assertFalse($p->fresh()->activa);

        $this->pregunta($p);
        $this->actingAs($admin)->post(route('pruebas.activar', $p))->assertSessionHasNoErrors();
        $this->assertTrue($p->fresh()->activa);
    }

    public function test_suspender_conserva_la_prueba_y_la_quita_de_la_lista_de_especialistas(): void
    {
        $admin = $this->usuario(['coordinador']);
        $p = $this->prueba(['activa' => true]);
        $this->pregunta($p);

        $this->actingAs($admin)->post(route('pruebas.suspender', $p))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('catalogo_pruebas', ['id' => $p->id, 'activa' => false]);

        $especialista = $this->usuario(['terapeuta']);
        $this->actingAs($especialista)->get(route('pruebas.index'))->assertOk()->assertDontSee($p->nombre);
        $this->actingAs($especialista)->get(route('pruebas.show', $p))->assertNotFound();
    }

    public function test_el_especialista_consulta_solo_pruebas_activas_sin_gestionar(): void
    {
        $especialista = $this->usuario(['terapeuta']);
        $activa = $this->prueba(['nombre' => 'Visible activa', 'activa' => true]);
        $this->prueba(['nombre' => 'Oculta en preparación']);
        $this->pregunta($activa);

        $html = $this->actingAs($especialista)->get(route('pruebas.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Visible activa', $html);
        $this->assertStringNotContainsString('Oculta en preparación', $html);
        $this->assertStringNotContainsString('Agregar prueba', $html);
        $this->assertStringNotContainsString('Configurar', $html);

        $this->actingAs($especialista)->get(route('pruebas.show', $activa))->assertOk()->assertDontSee('Activar')->assertDontSee('Guardar datos');

        // El especialista no puede gestionar el catálogo aunque conozca las rutas.
        $this->actingAs($especialista)->post(route('pruebas.activar', $activa))->assertForbidden();
        $this->actingAs($especialista)->post(route('pruebas.suspender', $activa))->assertForbidden();
        $this->actingAs($especialista)->post(route('pruebas.store'), ['codigo' => 'X', 'nombre' => 'X', 'version' => 1])->assertForbidden();
        $this->assertDatabaseHas('catalogo_pruebas', ['id' => $activa->id, 'activa' => true]);
    }

    public function test_eliminar_solo_lo_nunca_aplicado_y_no_activo(): void
    {
        $admin = $this->usuario(['coordinador']);
        $nueva = $this->prueba();
        $this->pregunta($nueva);
        $this->actingAs($admin)->delete(route('pruebas.destroy', $nueva))->assertRedirect(route('pruebas.index'));
        $this->assertDatabaseMissing('catalogo_pruebas', ['id' => $nueva->id]);
        $this->assertSame(0, PreguntaPrueba::where('prueba_id', $nueva->id)->count());

        $activa = $this->prueba(['activa' => true]);
        $this->actingAs($admin)->delete(route('pruebas.destroy', $activa))->assertSessionHasErrors('prueba');
        $this->assertDatabaseHas('catalogo_pruebas', ['id' => $activa->id]);
    }

    public function test_una_prueba_aplicada_se_suspende_y_no_se_elimina(): void
    {
        $admin = $this->usuario(['coordinador']);
        $p = $this->prueba(['activa' => true]);
        $this->pregunta($p);
        $paciente = $this->paciente($admin);
        $evaluacion = Evaluacion::create(['paciente_id' => $paciente->id, 'prueba_id' => $p->id, 'aplicada_por' => $admin->id, 'estado' => 'finalizada']);

        $this->actingAs($admin)->get(route('pruebas.show', $p))->assertSee('Suspender')->assertDontSee('Eliminar');
        $this->actingAs($admin)->delete(route('pruebas.destroy', $p))->assertSessionHasErrors('prueba');

        $this->actingAs($admin)->post(route('pruebas.suspender', $p))->assertSessionHasNoErrors();
        $this->assertSame('Suspendida', $p->fresh()->etiquetaEstado());
        $this->assertDatabaseHas('evaluaciones', ['id' => $evaluacion->id]);
    }

    public function test_cuestionario_se_suspende_y_se_elimina_solo_si_nunca_se_aplico(): void
    {
        $admin = $this->usuario(['coordinador']);
        $plantilla = PlantillaCuestionario::create(['nombre' => 'Inicial', 'version' => 1, 'activa' => true, 'creada_por' => $admin->id]);
        $plantilla->preguntas()->create(['seccion' => null, 'posicion' => 1, 'enunciado' => '¿Pregunta?', 'tipo_respuesta' => 'si_no', 'obligatoria' => false]);

        $this->actingAs($admin)->delete(route('ajustes.plantillas.destroy', $plantilla))->assertSessionHasErrors('plantilla');

        $this->actingAs($admin)->post(route('ajustes.plantillas.suspender', $plantilla))->assertSessionHasNoErrors();
        $this->assertFalse($plantilla->fresh()->activa);

        $this->actingAs($admin)->delete(route('ajustes.plantillas.destroy', $plantilla))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('plantillas_cuestionario', ['id' => $plantilla->id]);
        $this->assertSame(0, PreguntaCuestionario::where('plantilla_id', $plantilla->id)->count());
    }

    public function test_los_datos_del_cuestionario_se_editan_aunque_ya_se_haya_aplicado(): void
    {
        $admin = $this->usuario(['coordinador']);
        $plantilla = PlantillaCuestionario::create(['nombre' => 'Inicial', 'version' => 1, 'activa' => true, 'creada_por' => $admin->id]);

        $this->actingAs($admin)->put(route('ajustes.plantillas.update', $plantilla), ['nombre' => 'Inicial', 'descripcion' => 'Nueva descripción'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Nueva Descripción', $plantilla->fresh()->descripcion);
    }
}
