<?php

namespace Tests\Feature;

use App\Models\DocumentoPersonal;
use App\Models\Notificacion;
use App\Models\Rol;
use App\Models\SolicitudRegistro;
use App\Models\Usuario;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RegistroPersonalTest extends TestCase
{
    public function test_especialista_se_registra_y_queda_pendiente_con_documentos(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $this->post('/registro', $this->datosRegistro())->assertRedirect(route('registro.enviado'));

        $u = Usuario::where('correo', 'mariana@prueba.mx')->first();
        $this->assertSame('pendiente', $u->estado);
        $this->assertSame(7, DocumentoPersonal::count());
        $this->assertDatabaseHas('solicitudes_registro', ['usuario_id' => $u->id, 'estado' => 'pendiente']);
        $this->assertDatabaseHas('notificaciones', ['usuario_id' => $coord->id, 'tipo' => 'solicitud.nueva']);
        $this->assertNotNull($u->perfil->cursos()->first()->documento_personal_id);
    }

    public function test_la_matricula_es_obligatoria_en_el_registro(): void
    {
        $this->post('/registro', $this->datosRegistro(['matricula' => '']))
            ->assertSessionHasErrors('matricula');
    }

    public function test_la_matricula_rechaza_mas_de_20_caracteres(): void
    {
        $this->post('/registro', $this->datosRegistro(['matricula' => 'A12345678901234567890']))
            ->assertSessionHasErrors('matricula');
    }

    public function test_la_matricula_acepta_20_caracteres_alfanumericos(): void
    {
        $this->post('/registro', $this->datosRegistro(['matricula' => 'A1234567890123456789']))
            ->assertRedirect(route('registro.enviado'));
    }

    public function test_la_matricula_rechaza_espacios_y_caracteres_especiales(): void
    {
        $this->post('/registro', $this->datosRegistro(['matricula' => 'ABC-123']))
            ->assertSessionHasErrors('matricula');
        $this->post('/registro', $this->datosRegistro(['matricula' => 'ABC 123']))
            ->assertSessionHasErrors('matricula');
    }

    public function test_el_telefono_rechaza_10_digitos(): void
    {
        $this->post('/registro', $this->datosRegistro(['telefono' => '5512345678']))
            ->assertSessionHasErrors('telefono');
    }

    public function test_egresado_se_guarda_como_profesional_y_sin_semestre(): void
    {
        Storage::fake('local');
        $datos = $this->datosRegistro([
            'situacion_academica' => 'egresado',
            'semestre' => '',
            'tipo_perfil' => 'profesional',
        ]);

        $this->post('/registro', $datos)->assertRedirect(route('registro.enviado'));

        $perfil = Usuario::where('correo', 'mariana@prueba.mx')->firstOrFail()->perfil;
        $this->assertSame('profesional', $perfil->tipo_perfil);
        $this->assertNull($perfil->semestre);
    }

    public function test_el_semestre_debe_ser_del_uno_al_ocho_si_esta_cursando(): void
    {
        $this->post('/registro', $this->datosRegistro(['semestre' => 9]))
            ->assertSessionHasErrors('semestre');
    }

    public function test_egresado_no_puede_enviar_un_semestre(): void
    {
        $this->post('/registro', $this->datosRegistro([
            'situacion_academica' => 'egresado',
            'tipo_perfil' => 'profesional',
        ]))->assertSessionHasErrors('semestre');
    }

    public function test_el_registro_no_acepta_un_mismo_pdf_en_dos_apartados(): void
    {
        Storage::fake('local');
        $datos = $this->datosRegistro();
        $datos['documentos']['curp'] = $this->pdf('ine.pdf');

        $this->post('/registro', $datos)->assertSessionHasErrors('documentos.curp');
        $this->assertDatabaseMissing('usuarios', ['correo' => 'mariana@prueba.mx']);
        $this->assertSame(0, DocumentoPersonal::count());
    }

    public function test_rechaza_documentos_que_no_son_pdf_aunque_tengan_extension_pdf(): void
    {
        Storage::fake('local');
        $falso = UploadedFile::fake()->createWithContent('ine.pdf', 'esto no es un pdf');
        $datos = $this->datosRegistro();
        $datos['documentos']['ine'] = $falso;
        $this->post('/registro', $datos)->assertSessionHasErrors(); // la segunda capa (finfo sobre el contenido real) lo rechaza
        $this->assertDatabaseMissing('usuarios', ['correo' => 'mariana@prueba.mx']);
    }

    public function test_coordinador_aprueba_y_asigna_roles(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $this->post('/registro', $this->datosRegistro());
        $s = SolicitudRegistro::first();
        $roles = Rol::whereIn('clave', ['terapeuta', 'co_terapeuta'])->pluck('id')->all();

        $this->actingAs($coord)->post(route('solicitudes.aprobar', $s), ['roles' => $roles])->assertRedirect();
        $u = $s->usuario->fresh();
        $this->assertSame('activa', $u->estado);
        $this->assertEqualsCanonicalizing(['terapeuta', 'co_terapeuta'], $u->roles->pluck('clave')->all());

        auth()->logout();
        $this->post('/login', ['correo' => 'mariana@prueba.mx', 'contrasena' => 'Clave2026segura'])->assertRedirect(route('panel'));
    }

    public function test_rechazo_registra_motivo_y_permite_volver_a_solicitar(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $this->post('/registro', $this->datosRegistro());
        $s = SolicitudRegistro::first();
        $this->actingAs($coord)->post(route('solicitudes.rechazar', $s), ['motivo' => 'La INE no es legible, vuelve a enviarla.']);
        $this->assertSame('rechazada', $s->fresh()->estado);
        auth()->logout();

        $this->post('/login', ['correo' => 'mariana@prueba.mx', 'contrasena' => 'Clave2026segura'])->assertSessionHas('error');
        $this->post('/registro', $this->datosRegistro())->assertRedirect(route('registro.enviado'));
        $this->assertSame(2, SolicitudRegistro::count());
    }

    public function test_documentos_del_personal_solo_para_coordinador(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $admin = $this->usuario(['administrativo']);
        $tera = $this->usuario(['terapeuta']);
        $this->post('/registro', $this->datosRegistro());
        $doc = DocumentoPersonal::first();

        $this->actingAs($admin)->get(route('documentos.show', $doc->id))->assertForbidden();
        $this->actingAs($tera)->get(route('documentos.show', $doc->id))->assertForbidden();
        $this->actingAs($coord)->get(route('documentos.show', $doc->id))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->get('/storage/'.$doc->ruta)->assertNotFound();
    }

    public function test_documento_propio_del_coordinador_se_aprueba_y_reemplaza_sin_revision(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador', 'terapeuta']);

        $this->actingAs($coord)->withSession(['rol_activo' => 'terapeuta'])->post(route('perfil.documentos.store'), [
            'tipo' => 'ine', 'archivo' => $this->pdf('ine-inicial.pdf'),
        ])->assertSessionHasNoErrors()->assertSessionHas('exito', 'Documento incorporado y aprobado.');
        $anterior = DocumentoPersonal::where('perfil_personal_id', $coord->perfil->id)->where('tipo', 'ine')->firstOrFail();
        $this->assertSame('aprobado', $anterior->estado_revision);
        $this->assertSame($coord->id, $anterior->revisado_por);

        $this->post(route('perfil.documentos.store'), [
            'tipo' => 'ine', 'archivo' => $this->pdf('ine-actualizada.pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertSoftDeleted('documentos_personal', ['id' => $anterior->id]);
        $this->assertSame('aprobado', DocumentoPersonal::where('perfil_personal_id', $coord->perfil->id)
            ->where('tipo', 'ine')->firstOrFail()->estado_revision);
        $this->assertSame(0, Notificacion::where('tipo', 'documento.revision')->count());
    }
}