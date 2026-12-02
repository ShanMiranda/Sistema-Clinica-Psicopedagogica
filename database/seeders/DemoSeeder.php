<?php

namespace Database\Seeders;

use App\Models\AreaClinica;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Agenda;
use App\Services\Bitacoras;
use App\Services\Pacientes;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * DATOS DE DEMOSTRACIÓN (solo desarrollo / capacitación).
 * Ejecutar con: php artisan db:seed --class=DemoSeeder
 * Todas las personas son ficticias. Las cuentas comparten la contraseña DEMO
 * NUNCA usar en producción (el seeder se niega a ejecutarse con APP_ENV=production).
 */
class DemoSeeder extends Seeder
{
    public const CONTRASENA = 'Demo2026clinica';

    public const SEGURIDAD = 'Seguridad2026demo';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('El seeder de demostración no puede ejecutarse en producción.');

            return;
        }

        $this->call([RolesPermisosSeeder::class, CatalogosSeeder::class]);

        $julio = $this->usuario('coordinacion@demo.jeanpiaget.mx', 'Julio', 'Hernández', 'Ríos', ['coordinador', 'terapeuta'], seguridad: true);
        $ana = $this->usuario('administracion@demo.jeanpiaget.mx', 'Ana', 'Martínez', 'López', ['administrativo']);
        $sofia = $this->usuario('titular@demo.jeanpiaget.mx', 'Sofía', 'Ramírez', 'Cruz', ['titular'], areas: ['Neuropsicopedagogía', 'Aprendizaje']);
        $diego = $this->usuario('terapeuta@demo.jeanpiaget.mx', 'Diego', 'Torres', 'Vega', ['terapeuta'], areas: ['Lenguaje']);
        $lucia = $this->usuario('coterapeuta@demo.jeanpiaget.mx', 'Lucía', 'Flores', 'Mendoza', ['co_terapeuta'], tipo: 'practicante', areas: ['Lenguaje', 'Aprendizaje']);

        // Solicitud pendiente de revisión (sin documentos: solo para ver el flujo).
        $pendiente = Usuario::firstOrNew(['correo' => 'aspirante@demo.jeanpiaget.mx']);
        if (! $pendiente->exists) {
            $pendiente->contrasena = self::CONTRASENA;
            $pendiente->estado = 'pendiente';
            $pendiente->save();
            $pendiente->perfil()->create(['nombre' => 'Mariana', 'apellido_paterno' => 'Gómez', 'apellido_materno' => 'Salas', 'licenciatura' => 'Psicopedagogía', 'tipo_perfil' => 'practicante', 'modalidad' => 'vespertino', 'semestre' => 8]);
            $pendiente->solicitudesRegistro()->create(['rol_solicitado_id' => Rol::where('clave', 'terapeuta')->value('id'), 'estado' => 'pendiente', 'enviada_en' => now()->subHours(5)]);
        }

        if (Paciente::count() > 0) {
            return;
        }

        Auth::login($ana);
        $pacientes = app(Pacientes::class);
        $areas = AreaClinica::pluck('id', 'nombre');
        $datos = [
            ['Mateo', 'Sánchez', 'Ortiz', '2018-03-14', 'masculino', 'Primaria', '2°', 'Aprendizaje', 'Dificultad en lectoescritura reportada por la escuela.', ['Laura', 'Ortiz', 'Madre', '5512345678']],
            ['Valentina', 'Reyes', 'Luna', '2016-09-02', 'femenino', 'Primaria', '4°', 'Neuropsicopedagogía', 'Problemas de atención en clase.', ['Jorge', 'Reyes', 'Padre', '5598765432']],
            ['Santiago', 'Morales', 'Paz', '2019-11-21', 'masculino', 'Preescolar', '3°', 'Lenguaje', 'Retraso en la articulación de algunos fonemas.', ['Claudia', 'Paz', 'Madre', '5522334455']],
            ['Regina', 'Castillo', 'Núñez', '2015-06-30', 'femenino', 'Primaria', '5°', 'Aprendizaje', 'Bajo rendimiento en matemáticas.', ['Patricia', 'Núñez', 'Abuela', '5566778899']],
        ];
        $creados = [];
        foreach ($datos as [$n, $ap, $am, $fn, $sx, $nivel, $grado, $area, $motivo, [$tn, $ta, $par, $tel]]) {
            $creados[] = $pacientes->crear([
                'nombre' => $n, 'apellido_paterno' => $ap, 'apellido_materno' => $am, 'fecha_nacimiento' => $fn, 'sexo' => $sx,
                'escuela' => 'Escuela Primaria Benito Juárez', 'nivel_escolar' => $nivel, 'grado_escolar' => $grado,
                'area_clinica_id' => $areas[$area], 'motivo_consulta' => $motivo,
            ], [['nombre' => $tn, 'apellido_paterno' => $ta, 'parentesco' => $par, 'telefono_celular' => $tel, 'es_principal' => true, 'es_contacto_emergencia' => true]], $ana, true);
        }

        // Citas de demostración: historial reciente, citas de hoy y próximas.
        $agenda = app(Agenda::class);
        $hoy = now()->startOfDay();
        $plan = [
            // [paciente, días desde hoy, hora, responsable, co, área, desenlace]
            [0, -14, '10:00', $sofia, null, 'Aprendizaje', 'completada'],
            [0, -7, '10:00', $sofia, $lucia, 'Aprendizaje', 'completada'],
            [1, -6, '12:00', $sofia, null, 'Neuropsicopedagogía', 'inasistencia'],
            [2, -3, '09:00', $diego, $lucia, 'Lenguaje', 'completada'],
            [2, -1, '09:00', $diego, null, 'Lenguaje', 'en_curso'],
            [0, 0, '08:00', $sofia, null, 'Aprendizaje', 'en_curso'],
            [1, 0, '16:00', $julio, null, 'Neuropsicopedagogía', 'programada'],
            [3, 0, '17:00', $sofia, $lucia, 'Aprendizaje', 'programada'],
            [2, 1, '09:00', $diego, $lucia, 'Lenguaje', 'programada'],
            [3, 2, '11:00', $sofia, null, 'Aprendizaje', 'programada'],
            [1, 4, '13:00', $diego, null, 'Neuropsicopedagogía', 'programada'],
        ];
        foreach ($plan as [$p, $dias, $hora, $resp, $co, $area, $desenlace]) {
            $inicio = Carbon::parse($hoy->copy()->addDays($dias)->toDateString().' '.$hora);
            $cita = $agenda->agendar([
                'paciente_id' => $creados[$p]->id, 'area_clinica_id' => $areas[$area],
                'inicia_en' => $inicio, 'termina_en' => $inicio->copy()->addHour(),
                'responsable_id' => $resp->id, 'coterapeuta_id' => $co?->id, 'requiere_coterapeuta' => (bool) $co,
                'observaciones_administrativas' => $p === 0 ? 'Traer cuaderno de tareas.' : null,
            ], $ana, permitirPasado: true);
            $cita->refresh()->load('paciente', 'participantes', 'asistencia', 'bitacora');

            if (in_array($desenlace, ['completada', 'en_curso', 'inasistencia'], true) && $inicio->copy()->subHour()->isPast()) {
                $agenda->registrarAsistencia($cita, $desenlace !== 'inasistencia', $ana);
            }
            if ($desenlace === 'completada') {
                Auth::login($resp);
                app(Bitacoras::class)->guardar($cita->refresh()->load('asistencia', 'bitacora'), [
                    'objetivo' => 'Fortalecer la conciencia fonológica mediante actividades lúdicas.',
                    'descripcion_actividad' => 'Juego de rimas, segmentación silábica con palmadas y lectura guiada de un cuento breve.',
                    'observaciones' => 'Participó con entusiasmo. Mostró mayor seguridad en la segmentación; requiere apoyo en sílabas trabadas.',
                    'hora_inicio' => $inicio->format('H:i'), 'hora_termino' => $inicio->copy()->addMinutes(55)->format('H:i'),
                ], [], $resp, true);
                Auth::login($ana);
            }
        }
        Auth::logout();
    }

    private function usuario(string $correo, string $nombre, string $paterno, string $materno, array $roles, bool $seguridad = false, string $tipo = 'profesional', array $areas = []): Usuario
    {
        $u = Usuario::firstOrNew(['correo' => $correo]);
        if (! $u->exists) {
            $u->contrasena = self::CONTRASENA;
            $u->estado = 'activa';
            if ($seguridad) {
                $u->contrasena_seguridad = self::SEGURIDAD;
                $u->contrasena_seguridad_definida_en = now();
            }
            $u->save();
            $u->perfil()->create([
                'nombre' => $nombre, 'apellido_paterno' => $paterno, 'apellido_materno' => $materno, 'tipo_perfil' => $tipo,
                'modalidad' => 'matutino', 'licenciatura' => 'Psicopedagogía', 'telefono' => '55 1234 5678', 'sexo' => in_array($nombre, ['Ana', 'Sofía', 'Lucía']) ? 'femenino' : 'masculino',
            ]);
            $u->perfil->areas()->sync(AreaClinica::whereIn('nombre', $areas)->pluck('id'));
            $u->roles()->syncWithPivotValues(Rol::whereIn('clave', $roles)->pluck('id'), ['asignado_en' => now()]);
        }

        return $u;
    }
}