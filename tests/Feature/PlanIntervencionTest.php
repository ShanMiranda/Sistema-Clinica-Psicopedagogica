<?php

namespace Tests\Feature;

use App\Models\PlanIntervencion;
use App\Services\Archivos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Actualización 2026-12 (§ 9): plan de intervención en PDF con versiones.
 */
class PlanIntervencionTest extends TestCase
{
    private function archivoPdf(string $nombre = 'plan.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    public function test_la_migracion_crea_la_tabla_y_el_indice_de_vigencia(): void
    {
        $this->assertTrue(Schema::hasTable('planes_intervencion'));
        $this->assertTrue(Schema::hasColumns('planes_intervencion', ['paciente_id', 'version', 'ruta', 'sha256', 'vigente', 'reemplazado_en']));
    }

    public function test_la_coordinacion_carga_la_primera_version(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $p = $this->paciente($coord);

        $this->actingAs($coord)->post(route('planes.store', $p), ['plan' => $this->archivoPdf(), 'nota' => 'Plan inicial'])->assertRedirect();

        $plan = PlanIntervencion::where('paciente_id', $p->id)->firstOrFail();
        $this->assertSame(1, $plan->version);
        $this->assertTrue($plan->vigente);
        $this->assertSame('Plan inicial', $plan->nota);
        Storage::disk('local')->assertExists($plan->ruta);
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'subir_plan', 'auditable_id' => $p->id]);
    }

    public function test_sustituir_conserva_la_version_anterior_como_historial(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $p = $this->paciente($coord);
        $this->actingAs($coord)->post(route('planes.store', $p), ['plan' => $this->archivoPdf()])->assertRedirect();
        $this->actingAs($coord)->post(route('planes.store', $p), ['plan' => $this->archivoPdf('nuevo.pdf')])->assertRedirect();

        $v1 = PlanIntervencion::where('paciente_id', $p->id)->where('version', 1)->firstOrFail();
        $v2 = PlanIntervencion::where('paciente_id', $p->id)->where('version', 2)->firstOrFail();
        $this->assertFalse($v1->vigente);
        $this->assertNotNull($v1->reemplazado_en);
        $this->assertTrue($v2->vigente);
        $this->assertSame(1, PlanIntervencion::where('paciente_id', $p->id)->where('vigente', true)->count());
        Storage::disk('local')->assertExists($v1->ruta);
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'sustituir_plan', 'auditable_id' => $p->id]);
    }

    public function test_solo_coordinacion_y_asignados_suben_el_plan(): void
    {
        Storage::fake('local');
        $admin = $this->usuario(['administrativo']);
        $asignado = $this->usuario(['terapeuta']);
        $ajeno = $this->usuario(['terapeuta']);
        $p = $this->paciente($admin);
        $this->cita($admin, $p, $asignado);

        $this->actingAs($ajeno)->post(route('planes.store', $p), ['plan' => $this->archivoPdf()])->assertForbidden();
        $this->actingAs($admin)->post(route('planes.store', $p), ['plan' => $this->archivoPdf()])->assertForbidden();
        $this->actingAs($asignado)->post(route('planes.store', $p), ['plan' => $this->archivoPdf()])->assertRedirect();
        $this->assertSame(1, PlanIntervencion::where('paciente_id', $p->id)->count());
    }

    public function test_solo_se_aceptan_pdf(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $p = $this->paciente($coord);

        $this->actingAs($coord)->post(route('planes.store', $p), ['plan' => UploadedFile::fake()->create('plan.jpg', 20, 'image/jpeg')])
            ->assertSessionHasErrors('plan');
        $this->assertSame(0, PlanIntervencion::count());
    }

    public function test_cualquier_usuario_de_la_clinica_consulta_el_plan_con_cabeceras_seguras(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $p = $this->paciente($coord);
        $this->actingAs($coord)->post(route('planes.store', $p), ['plan' => $this->archivoPdf()])->assertRedirect();
        $plan = PlanIntervencion::where('paciente_id', $p->id)->firstOrFail();

        $admin = $this->usuario(['administrativo']);
        $r = $this->actingAs($admin)->get(route('planes.ver', [$p, $plan]))->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertSame('nosniff', $r->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString("frame-ancestors 'self'", $r->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'consultar_plan', 'usuario_id' => $admin->id]);

        $descarga = $this->actingAs($admin)->get(route('planes.ver', [$p, $plan, 'descargar' => 1]))->assertOk();
        $descarga->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString("frame-ancestors 'none'", $descarga->headers->get('Content-Security-Policy'));
    }

    public function test_un_archivo_alterado_no_se_entrega(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $p = $this->paciente($coord);
        $this->actingAs($coord)->post(route('planes.store', $p), ['plan' => $this->archivoPdf()])->assertRedirect();
        $plan = PlanIntervencion::where('paciente_id', $p->id)->firstOrFail();

        Storage::disk(Archivos::DISCO)->put($plan->ruta, "%PDF-1.4\nalterado\n%%EOF");

        $this->actingAs($coord)->get(route('planes.ver', [$p, $plan]))->assertStatus(409);
    }

    public function test_el_expediente_muestra_el_plan_y_oculta_la_subida_a_quien_no_puede_cargarlo(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $p = $this->paciente($coord);
        $this->actingAs($coord)->post(route('planes.store', $p), ['plan' => $this->archivoPdf()])->assertRedirect();

        $admin = $this->usuario(['administrativo']);
        $this->actingAs($admin)->get(route('pacientes.show', [$p, 'pestana' => 'plan']))->assertOk()
            ->assertSee('Versión vigente: 1')->assertDontSee('name="plan"', false);
        $this->actingAs($coord)->get(route('pacientes.show', [$p, 'pestana' => 'plan']))->assertOk()
            ->assertSee('name="plan"', false);
    }

    public function test_el_listado_indica_si_el_paciente_tiene_plan(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $con = $this->paciente($coord, ['nombre' => 'Con']);
        $sin = $this->paciente($coord, ['nombre' => 'Sin']);
        $this->actingAs($coord)->post(route('planes.store', $con), ['plan' => $this->archivoPdf()])->assertRedirect();

        $html = $this->actingAs($coord)->get(route('pacientes.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Plan de intervención', $html);
        $this->assertStringContainsString('No disponible', $html);
        $this->assertStringContainsString(route('pacientes.show', [$con, 'pestana' => 'plan']), $html);
    }
}
