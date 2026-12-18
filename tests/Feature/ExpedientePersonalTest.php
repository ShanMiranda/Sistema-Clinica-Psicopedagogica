<?php

namespace Tests\Feature;

use App\Models\DocumentoPersonal;
use App\Models\Rol;
use App\Models\SolicitudRegistro;
use App\Models\Usuario;
use App\Services\RegistroTemporal;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ExpedientePersonalTest extends TestCase
{

    #[Test]
    public function el_colaborador_envia_un_documento_y_queda_en_revision(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $terapeuta = $this->usuario(['terapeuta']);

        $this->actingAs($terapeuta)->post(route('perfil.documentos.store'), ['tipo' => 'ine', 'archivo' => $this->pdf()])
            ->assertRedirect(route('perfil.show').'#expediente');

        $doc = DocumentoPersonal::firstOrFail();
        $this->assertSame('en_revision', $doc->estado_revision);
        $this->assertDatabaseHas('notificaciones', ['usuario_id' => $coord->id, 'tipo' => 'documento.revision']);
        $this->get(route('documentos.show', $doc->id))->assertForbidden();
        $this->post(route('documentos.aprobar', $doc))->assertForbidden();
    }

    #[Test]
    public function un_documento_aprobado_bloquea_nuevas_cargas_en_su_apartado(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $terapeuta = $this->usuario(['terapeuta']);
        $this->actingAs($coord)->post(route('documentos.store', $terapeuta), ['tipo' => 'ine', 'archivo' => $this->pdf('ine-aprobado.pdf')])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($terapeuta)->post(route('perfil.documentos.store'), ['tipo' => 'ine', 'archivo' => $this->pdf('ine-nuevo.pdf')])
            ->assertSessionHasErrors('archivo');
        $this->actingAs($coord)->post(route('documentos.store', $terapeuta), ['tipo' => 'ine', 'archivo' => $this->pdf('ine-otro.pdf')])
            ->assertSessionHasErrors('archivo');

        $this->assertSame(1, DocumentoPersonal::count());
        $this->actingAs($terapeuta)->get(route('perfil.show'))->assertOk()->assertSee('value="ine" disabled', false);
        $this->actingAs($coord)->get(route('personal.show', $terapeuta))->assertOk()->assertSee('value="ine" disabled', false);
    }

    #[Test]
    public function coordinacion_aprueba_varios_documentos_en_lote(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $terapeuta = $this->usuario(['terapeuta']);

        foreach (['ine', 'curp'] as $tipo) {
            $this->actingAs($terapeuta)->post(route('perfil.documentos.store'), [
                'tipo' => $tipo,
                'archivo' => $this->pdf("{$tipo}.pdf"),
            ])->assertRedirect()->assertSessionHasNoErrors();
        }

        $ids = DocumentoPersonal::where('perfil_personal_id', $terapeuta->perfil->id)->pluck('id')->all();
        $this->actingAs($coord)->get(route('personal.show', $terapeuta))
            ->assertOk()->assertSee('Aprobar seleccionados');

        $this->post(route('documentos.aprobar-lote', $terapeuta), ['documentos' => $ids])
            ->assertRedirect(route('personal.show', $terapeuta).'#expediente')
            ->assertSessionHasNoErrors();

        $this->assertSame(2, DocumentoPersonal::whereIn('id', $ids)->where('estado_revision', 'aprobado')->count());
    }

    #[Test]
    public function la_aprobacion_masiva_se_limita_al_expediente_y_a_coordinacion(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $terapeuta = $this->usuario(['terapeuta']);
        $otro = $this->usuario(['terapeuta']);
        $this->actingAs($terapeuta)->post(route('perfil.documentos.store'), ['tipo' => 'ine', 'archivo' => $this->pdf()]);
        $documento = DocumentoPersonal::firstOrFail();

        $this->actingAs($terapeuta)->post(route('documentos.aprobar-lote', $terapeuta), ['documentos' => [$documento->id]])
            ->assertForbidden();
        $this->actingAs($coord)->post(route('documentos.aprobar-lote', $otro), ['documentos' => [$documento->id]])
            ->assertSessionHasErrors('documentos');

        $this->assertSame('en_revision', $documento->fresh()->estado_revision);
    }

    #[Test]
    public function el_mismo_pdf_no_se_acepta_en_dos_apartados(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $terapeuta = $this->usuario(['terapeuta']);
        $this->actingAs($coord)->post(route('documentos.store', $terapeuta), ['tipo' => 'ine', 'archivo' => $this->pdf('mismo.pdf')])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($coord)->post(route('documentos.store', $terapeuta), ['tipo' => 'curp', 'archivo' => $this->pdf('mismo.pdf')])
            ->assertSessionHasErrors('archivo');

        $this->assertSame(1, DocumentoPersonal::count());
    }

    #[Test]
    public function rechazar_exige_motivo_y_lo_muestra_al_colaborador(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $terapeuta = $this->usuario(['terapeuta']);
        $this->actingAs($terapeuta)->post(route('perfil.documentos.store'), ['tipo' => 'cv', 'archivo' => $this->pdf()]);
        $doc = DocumentoPersonal::firstOrFail();

        $this->actingAs($coord)->post(route('documentos.rechazar', $doc), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->post(route('documentos.rechazar', $doc), ['motivo' => 'El archivo está ilegible'])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('rechazado', $doc->fresh()->estado_revision);
        $this->actingAs($terapeuta)->get(route('perfil.show'))->assertOk()->assertSee('El archivo está ilegible');

        $this->post(route('perfil.documentos.store'), ['tipo' => 'cv', 'archivo' => $this->pdf()])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSoftDeleted($doc);
        $this->assertSame('en_revision', DocumentoPersonal::latest('id')->firstOrFail()->estado_revision);
    }

    #[Test]
    public function cancelar_aprobacion_conserva_pdf_historial_y_permite_otra_carga(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $terapeuta = $this->usuario(['terapeuta']);
        $this->actingAs($coord)->post(route('documentos.store', $terapeuta), [
            'tipo' => 'ine', 'archivo' => $this->pdf('ine-aprobado.pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $doc = DocumentoPersonal::firstOrFail();
        $id = $doc->id;
        $ruta = $doc->ruta;
        $revisadoPor = $doc->revisado_por;
        $revisadoEn = $doc->revisado_en->toISOString();
        $motivo = 'La aprobación se asignó por error';

        $this->actingAs($terapeuta)->post(route('perfil.documentos.store'), [
            'tipo' => 'curp', 'archivo' => $this->pdf('curp-en-revision.pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $pendiente = DocumentoPersonal::where('tipo', 'curp')->firstOrFail();
        $this->actingAs($coord)->post(route('documentos.cancelar-aprobacion', $pendiente), ['motivo' => $motivo])
            ->assertSessionHasErrors('documento');
        $this->assertSame('en_revision', $pendiente->fresh()->estado_revision);

        $this->actingAs($terapeuta)->post(route('documentos.cancelar-aprobacion', $doc), ['motivo' => $motivo])->assertForbidden();
        $this->actingAs($coord)->post(route('documentos.cancelar-aprobacion', $doc), ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->post(route('documentos.cancelar-aprobacion', $doc), ['motivo' => $motivo])
            ->assertRedirect()->assertSessionHasNoErrors();

        $cancelado = DocumentoPersonal::withTrashed()->findOrFail($id);
        $this->assertSoftDeleted($cancelado);
        $this->assertTrue($cancelado->aprobacion_cancelada);
        $this->assertSame($motivo, $cancelado->motivo_cancelacion);
        $this->assertSame('aprobado', $cancelado->estado_revision);
        $this->assertSame($revisadoPor, $cancelado->revisado_por);
        $this->assertSame($revisadoEn, $cancelado->revisado_en->toISOString());
        $this->assertTrue(Storage::disk('local')->exists($ruta));
        $this->assertDatabaseHas('auditoria_movimientos', [
            'accion' => 'cancelar_aprobacion_documento', 'auditable_id' => $id, 'justificacion' => $motivo,
        ]);
        $this->assertDatabaseHas('notificaciones', [
            'usuario_id' => $terapeuta->id, 'tipo' => 'documento.aprobacion_cancelada',
        ]);
        $this->actingAs($coord)->get(route('personal.show', $terapeuta))
            ->assertOk()->assertSee('Aprobación cancelada')->assertSee($motivo);

        $this->actingAs($terapeuta)->post(route('perfil.documentos.store'), [
            'tipo' => 'ine', 'archivo' => $this->pdf('ine-nuevo.pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSoftDeleted($cancelado);
        $this->assertDatabaseHas('documentos_personal', [
            'perfil_personal_id' => $terapeuta->perfil->id, 'tipo' => 'ine', 'estado_revision' => 'en_revision', 'deleted_at' => null,
        ]);
    }

    #[Test]
    public function el_expediente_indica_los_documentos_pendientes(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $terapeuta = $this->usuario(['terapeuta']);
        $this->assertSame(6, $terapeuta->perfil->documentosPendientes());

        $this->actingAs($coord)->post(route('documentos.store', $terapeuta), ['tipo' => 'curp', 'archivo' => $this->pdf()]);
        $this->assertSame(5, $terapeuta->perfil->fresh()->documentosPendientes());
        $this->get(route('personal.show', $terapeuta))->assertOk()->assertSee('5 documentos pendientes');
    }

    #[Test]
    public function los_documentos_del_registro_se_aprueban_con_la_solicitud(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $this->post('/registro', $this->datosRegistro());
        $this->assertSame(7, DocumentoPersonal::where('estado_revision', 'en_revision')->count());

        $solicitud = SolicitudRegistro::firstOrFail();
        $this->actingAs($coord)->post(route('solicitudes.aprobar', $solicitud), ['roles' => [Rol::where('clave', 'terapeuta')->value('id')]]);
        $this->assertSame(7, DocumentoPersonal::where('estado_revision', 'aprobado')->count());
    }

    // --- Contactos de emergencia

    #[Test]
    public function el_colaborador_registra_hasta_tres_contactos_y_conserva_al_menos_uno(): void
    {
        $terapeuta = $this->usuario(['terapeuta']);
        $this->actingAs($terapeuta);
        foreach (['Rosa', 'Luis', 'Ana'] as $nombre) {
            $this->post(route('contactos.store', $terapeuta), ['nombre' => $nombre, 'parentesco' => 'Familiar', 'telefono' => '55 1234 5678'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post(route('contactos.store', $terapeuta), ['nombre' => 'Cuarto', 'parentesco' => 'Amigo', 'telefono' => '5512345678'])
            ->assertSessionHasErrors('nombre');

        $contactos = $terapeuta->perfil->contactosEmergencia()->orderBy('id')->get();
        $this->put(route('contactos.update', $contactos[0]), ['nombre' => 'Rosa María', 'parentesco' => 'Madre', 'telefono' => '5598765432'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Rosa María', $contactos[0]->fresh()->nombre);

        $this->delete(route('contactos.destroy', $contactos[1]));
        $this->delete(route('contactos.destroy', $contactos[2]));
        $this->delete(route('contactos.destroy', $contactos[0]))->assertSessionHasErrors('contacto');
        $this->assertSame(1, $terapeuta->perfil->contactosEmergencia()->count());
    }

    #[Test]
    public function solo_el_dueno_o_la_coordinacion_editan_los_contactos(): void
    {
        $coord = $this->usuario(['coordinador']);
        $terapeuta = $this->usuario(['terapeuta']);
        $otro = $this->usuario(['terapeuta']);
        $contacto = $terapeuta->perfil->contactosEmergencia()->create(['nombre' => 'Rosa', 'parentesco' => 'Madre', 'telefono' => '5598765432']);

        $this->actingAs($otro)->put(route('contactos.update', $contacto), ['nombre' => 'X', 'parentesco' => 'X', 'telefono' => '5512345678'])->assertForbidden();
        $this->actingAs($coord)->put(route('contactos.update', $contacto), ['nombre' => 'Rosa', 'parentesco' => 'Madre', 'telefono' => '5511112222'])
            ->assertRedirect(route('personal.show', $terapeuta).'#contactos');
    }

    #[Test]
    public function el_registro_acepta_varios_contactos_de_emergencia(): void
    {
        Storage::fake('local');
        $datos = $this->datosRegistro();
        $datos['contactos'][] = ['nombre' => 'Pedro', 'apellido_materno' => 'Ruiz', 'parentesco' => 'Hermano', 'telefono' => '5511223344'];
        $this->post('/registro', $datos)->assertRedirect(route('registro.enviado'));

        $this->assertSame(2, Usuario::where('correo', 'mariana@prueba.mx')->first()->perfil->contactosEmergencia()->count());
    }

    // --- CURP y sexo

    #[Test]
    public function el_sexo_solo_admite_femenino_o_masculino(): void
    {
        Storage::fake('local');
        $this->post('/registro', $this->datosRegistro(['sexo' => 'otro']))->assertSessionHasErrors('sexo');
    }

    #[Test]
    public function la_curp_se_normaliza_y_debe_coincidir_con_los_datos(): void
    {
        Storage::fake('local');
        $this->post('/registro', $this->datosRegistro(['fecha_nacimiento' => '1998-04-13']))->assertSessionHasErrors('curp');
        $this->post('/registro', $this->datosRegistro(['curp' => 'gosm 980412 mdfmlr06']))->assertRedirect(route('registro.enviado'));
        $this->assertDatabaseHas('perfiles_personal', ['curp' => 'GOSM980412MDFMLR06']);
    }

    #[Test]
    public function la_curp_del_paciente_usa_la_misma_regla(): void
    {
        $admin = $this->usuario(['administrativo']);
        $this->actingAs($admin)->post(route('pacientes.store'), [
            'nombre' => 'Sofía', 'apellido_paterno' => 'Mena', 'fecha_nacimiento' => '2017-05-10', 'sexo' => 'femenino',
            'curp' => 'MESO170510MDFNNF09', 'area_clinica_id' => $this->area(), 'confirmar_no_duplicado' => 1,
            'tutores' => [['nombre' => 'Laura', 'apellido_paterno' => 'Mena', 'parentesco' => 'Madre', 'telefono_celular' => '5512345678', 'es_principal' => 1]],
        ])->assertSessionHasErrors('curp');
    }

    // ---Archivos temporales del registro

    #[Test]
    public function los_pdf_validos_se_conservan_si_el_registro_tiene_errores(): void
    {
        Storage::fake('local');
        $this->post('/registro', $this->datosRegistro(['direccion' => '']))->assertSessionHasErrors('direccion');
        $this->assertNotEmpty(Storage::disk('local')->allFiles(RegistroTemporal::CARPETA));
        $this->get('/registro')->assertOk()->assertSee('Conservado de tu envío anterior');

        // Re-seleccionar archivos conservados no debe agregar copias de las constancias.
        $datos = $this->datosRegistro();
        $this->post('/registro', $datos)->assertRedirect(route('registro.enviado'));

        $this->assertSame(7, DocumentoPersonal::count());
        $this->assertSame([], Storage::disk('local')->allFiles(RegistroTemporal::CARPETA));
    }

    #[Test]
    public function los_temporales_abandonados_se_borran_despues_de_dos_horas(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put(RegistroTemporal::CARPETA.'/abandonado/a.pdf', '%PDF-1.4');
        touch(Storage::disk('local')->path(RegistroTemporal::CARPETA.'/abandonado/a.pdf'), now()->subHours(3)->getTimestamp());
        Storage::disk('local')->put(RegistroTemporal::CARPETA.'/reciente/b.pdf', '%PDF-1.4');

        $this->artisan('clinica:limpiar-temporales')->assertSuccessful();
        $this->assertFalse(Storage::disk('local')->exists(RegistroTemporal::CARPETA.'/abandonado/a.pdf'));
        $this->assertTrue(Storage::disk('local')->exists(RegistroTemporal::CARPETA.'/reciente/b.pdf'));
    }

    // ---Mi perfil

    #[Test]
    public function el_administrativo_no_ve_historial_de_citas_en_su_perfil(): void
    {
        $this->actingAs($this->usuario(['administrativo']))->get(route('perfil.show'))->assertOk()->assertDontSee('Historial de citas');
        $this->actingAs($this->usuario(['terapeuta']))->get(route('perfil.show'))->assertOk()->assertSee('Historial de citas');
    }
}
