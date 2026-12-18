<?php

namespace Tests;

use App\Models\AreaClinica;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Agenda;
use App\Services\Pacientes;
use Carbon\Carbon;
use Database\Seeders\CatalogosSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\UploadedFile;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected const CLAVE = 'Clave2026segura';

    protected const SEGURIDAD = 'Seguridad2026x';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesPermisosSeeder::class, CatalogosSeeder::class]);
    }

    protected function area(int $i = 0): int
    {
        return AreaClinica::orderBy('id')->skip($i)->value('id');
    }

    protected function usuario(array $roles, array $extra = []): Usuario
    {
        static $n = 0;
        $n++;
        $u = new Usuario(['correo' => $extra['correo'] ?? "persona{$n}@prueba.mx"]);
        $u->contrasena = self::CLAVE;
        $u->estado = $extra['estado'] ?? 'activa';
        if (in_array('coordinador', $roles, true)) {
            $u->contrasena_seguridad = self::SEGURIDAD;
        }
        $u->save();
        $u->perfil()->create(['nombre' => $extra['nombre'] ?? "Persona{$n}", 'apellido_paterno' => 'Prueba']);
        $u->roles()->syncWithPivotValues(Rol::whereIn('clave', $roles)->pluck('id'), ['asignado_en' => now()]);

        return $u->fresh();
    }

    protected function paciente(Usuario $actor, array $datos = []): Paciente
    {
        $this->actingAs($actor);

        return app(Pacientes::class)->crear(array_merge([
            'nombre' => 'Niña'.uniqid(), 'apellido_paterno' => 'Ejemplo', 'fecha_nacimiento' => '2017-05-10', 'area_clinica_id' => $this->area(),
        ], $datos), [['nombre' => 'Tutor'.uniqid(), 'apellido_paterno' => 'Ejemplo', 'parentesco' => 'Madre', 'telefono_celular' => '5512345678']], $actor, true);
    }

    protected function cita(Usuario $actor, Paciente $p, Usuario $responsable, ?Usuario $co = null, ?Carbon $inicio = null, bool $historica = false): Cita
    {
        $this->actingAs($actor);
        $inicio ??= now()->addDays(2)->setTime(10, 0);

        return app(Agenda::class)->agendar([
            'paciente_id' => $p->id, 'area_clinica_id' => $this->area(), 'inicia_en' => $inicio, 'termina_en' => $inicio->copy()->addHour(),
            'responsable_id' => $responsable->id, 'coterapeuta_id' => $co?->id, 'requiere_coterapeuta' => (bool) $co,
        ], $actor, null, $historica);
    }

    /** Datos completos y válidos del registro público de especialistas. */
    protected function datosRegistro(array $extra = []): array
    {
        return array_merge([
            'rol_solicitado' => 'terapeuta', 'nombre' => 'Mariana', 'apellido_paterno' => 'Gómez', 'apellido_materno' => 'Salas',
            'fecha_nacimiento' => '1998-04-12', 'sexo' => 'femenino', 'curp' => 'GOSM980412MDFMLR06', 'telefono' => '5512345678',
            'correo' => 'mariana@prueba.mx', 'direccion' => 'Calle 1, CDMX', 'contrasena' => 'Clave2026segura', 'contrasena_confirmation' => 'Clave2026segura',
            'contactos' => [['nombre' => 'Rosa', 'apellido_paterno' => 'Salas', 'parentesco' => 'Madre', 'telefono' => '5598765432']],
            'licenciatura' => 'Psicopedagogía', 'matricula' => 'MAT-2026-001', 'situacion_academica' => 'cursando',
            'modalidad' => 'vespertino', 'tipo_perfil' => 'practicante', 'semestre' => 8,
            'areas' => [$this->area(), $this->area(1)], 'cursos' => [['nombre' => 'Lectoescritura', 'institucion' => 'UNAM']], 'aviso_privacidad' => '1',
            'documentos' => [
                'ine' => $this->pdf('ine.pdf'), 'curp' => $this->pdf('curp.pdf'), 'cv' => $this->pdf('cv.pdf'),
                'historial_academico' => $this->pdf('historial.pdf'), 'comprobante_domicilio' => $this->pdf('domicilio.pdf'),
                'constancia_curso' => [$this->pdf('c1.pdf'), $this->pdf('c2.pdf')],
            ],
        ], $extra);
    }

    protected function pdf(string $nombre = 'documento.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nombre, "%PDF-1.4\n% ".hash('sha256', $nombre)."\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    protected function imagenPng(string $nombre = 'evidencia.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');

        return UploadedFile::fake()->createWithContent($nombre, $png);
    }
}
