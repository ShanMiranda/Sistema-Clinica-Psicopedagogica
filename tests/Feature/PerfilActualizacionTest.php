<?php

namespace Tests\Feature;

use App\Models\AreaClinica;
use App\Models\SolicitudAutorizacion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PerfilActualizacionTest extends TestCase
{
    private function datosActuales(array $cambios = []): array
    {
        return array_merge([
            'correo' => null, 'nombre' => null, 'apellido_paterno' => null, 'apellido_materno' => null,
            'curp' => null, 'fecha_nacimiento' => null, 'sexo' => null, 'licenciatura' => null, 'modalidad' => null,
            'tipo_perfil' => null, 'areas' => [],
        ], $cambios);
    }

    public function test_los_datos_profesionales_se_solicitan_y_no_cambian_hasta_aprobarse(): void
    {
        Storage::fake('local');
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);
        $area = AreaClinica::activas()->first();
        $antes = $t->perfil->fresh()->licenciatura;

        $this->actingAs($t)->post(route('perfil.datos.solicitar'), [
            'campos' => [
                'correo' => $t->correo, 'nombre' => $t->perfil->nombre, 'apellido_paterno' => $t->perfil->apellido_paterno,
                'licenciatura' => 'Psicopedagogía', 'sexo' => 'femenino', 'modalidad' => 'matutino', 'areas' => [$area->id],
            ],
            'autorizacion' => ['modo' => 'remota', 'justificacion' => 'Actualizar mi licenciatura y mis áreas'],
        ])->assertSessionHasNoErrors();

        $s = SolicitudAutorizacion::where('operacion', 'perfil.corregir_datos')->firstOrFail();
        $this->assertSame('pendiente', $s->estado);
        $this->assertSame($antes, $t->perfil->fresh()->licenciatura, 'Nada cambia antes de aprobarse.');
        $this->assertSame(0, $t->perfil->fresh()->areas()->count());

        $this->actingAs($coord)->post(route('autorizaciones.aprobar', $s), ['contrasena_seguridad' => self::SEGURIDAD])->assertSessionHasNoErrors();

        $perfil = $t->perfil->fresh();
        $this->assertSame('Psicopedagogía', $perfil->licenciatura);
        $this->assertSame('femenino', $perfil->sexo);
        $this->assertSame('matutino', $perfil->modalidad);
        $this->assertEqualsCanonicalizing([$area->id], $perfil->areas()->pluck('area_clinica_id')->all());
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'correccion_critica', 'auditable_id' => $t->id]);
    }

    public function test_sin_cambios_no_se_crea_solicitud(): void
    {
        $t = $this->usuario(['terapeuta']);
        $this->actingAs($t)->post(route('perfil.datos.solicitar'), [
            'campos' => ['correo' => $t->correo, 'nombre' => $t->perfil->nombre, 'apellido_paterno' => $t->perfil->apellido_paterno],
            'autorizacion' => ['modo' => 'remota', 'justificacion' => 'Sin cambios reales en mis datos'],
        ])->assertSessionHas('aviso');
        $this->assertSame(0, SolicitudAutorizacion::where('operacion', 'perfil.corregir_datos')->count());
    }

    public function test_la_fotografia_se_recodifica_y_reemplaza_la_anterior(): void
    {
        Storage::fake('local');
        $t = $this->usuario(['terapeuta']);

        $this->actingAs($t)->post(route('perfil.foto.guardar'), ['foto' => UploadedFile::fake()->image('yo.jpg', 300, 300)])->assertSessionHasNoErrors();
        $primera = $t->perfil->fresh()->foto_ruta;
        $this->assertNotNull($primera);
        Storage::disk('local')->assertExists($primera);
        $this->assertSame([300, 300], array_slice(getimagesize(Storage::disk('local')->path($primera)), 0, 2));
        $this->actingAs($t)->get(route('perfil.show'))->assertSee('Cambiar fotografía')->assertDontSee('Subir fotografía');

        $this->actingAs($t)->post(route('perfil.foto.guardar'), ['foto' => UploadedFile::fake()->image('otra.png', 250, 260)])->assertSessionHasNoErrors();
        $segunda = $t->perfil->fresh()->foto_ruta;
        $this->assertNotSame($primera, $segunda);
        Storage::disk('local')->assertMissing($primera);
        Storage::disk('local')->assertExists($segunda);
        $this->assertStringEndsWith('.png', $segunda);

        $this->actingAs($t)->get(route('perfil.foto', $t))->assertOk();
        $this->actingAs($t)->delete(route('perfil.foto.eliminar'))->assertSessionHasNoErrors();
        $this->assertNull($t->perfil->fresh()->foto_ruta);
        Storage::disk('local')->assertMissing($segunda);
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'actualizar', 'modulo' => 'perfil', 'usuario_id' => $t->id]);
    }

    public function test_la_fotografia_rechaza_tamanos_y_formatos_no_validos(): void
    {
        Storage::fake('local');
        $t = $this->usuario(['terapeuta']);

        $this->actingAs($t)->post(route('perfil.foto.guardar'), ['foto' => UploadedFile::fake()->image('chica.jpg', 120, 120)])
            ->assertSessionHasErrors('foto');
        $this->actingAs($t)->post(route('perfil.foto.guardar'), ['foto' => UploadedFile::fake()->create('documento.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('foto');
        $this->assertNull($t->perfil->fresh()->foto_ruta);
    }

    public function test_el_perfil_muestra_contactos_y_seguridad_antes_que_los_documentos(): void
    {
        $t = $this->usuario(['terapeuta']);
        $html = $this->actingAs($t)->get(route('perfil.show'))->assertOk()->getContent();

        $this->assertStringContainsString('Foto de perfil', $html);
        $this->assertStringContainsString('Subir fotografía', $html);
        $this->assertStringNotContainsString('Cambiar fotografía', $html);
        $this->assertLessThan(strpos($html, 'Mis documentos'), strpos($html, 'Contraseñas'), 'Seguridad va en la columna izquierda.');
        $this->assertLessThan(strpos($html, 'Mis documentos'), strpos($html, 'Contacto'), 'Contacto va en la columna izquierda.');
        $this->assertStringContainsString('placeholder="Teléfono con lada"', $html);
        $this->assertStringContainsString('placeholder="Calle, número y colonia"', $html);
        $this->assertStringContainsString('placeholder="Nombre del contacto"', $html);
        $this->assertStringContainsString('placeholder="Nombre(s)"', $html);
        $this->assertStringContainsString('placeholder="correo@ejemplo.com"', $html);
        $this->assertStringContainsString('name="campos[sexo]"', $html);
        $this->assertStringContainsString('name="campos[areas][]"', $html);
    }
}
