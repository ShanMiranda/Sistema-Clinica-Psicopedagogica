<?php

namespace App\Http\Controllers;

use App\Models\AreaClinica;
use App\Models\Configuracion;
use App\Models\PlantillaCuestionario;
use App\Models\PreguntaCuestionario;
use App\Services\Auditoria;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Catálogos (áreas clínicas), parámetros y estructura del cuestionario inicial. */
class AjustesController extends Controller
{
    /**
     * Parámetros editables en Ajustes, con nombre claro y UNIDAD explícita (decisión 11-A: no cambia
     * cómo se guardan). «minutos_autorizacion_presencial» ya no se muestra (decisión 10-A): la
     * autorización presencial se usa en el mismo momento, así que su vigencia no tenía efecto real;
     * el valor se conserva en la tabla configuraciones.
     */
    public const PARAMETROS = [
        'duracion_sesion_minutos' => [
            'etiqueta' => 'Duración predeterminada de una sesión', 'unidad' => 'minutos',
            'ayuda' => 'Duración predeterminada de una sesión (de 30 a 60 minutos).',
            'reglas' => ['required', 'integer', 'between:30,60'],
        ],
        'intervalo_calendario_minutos' => [
            'etiqueta' => 'Intervalo para elegir la hora de las citas', 'unidad' => 'minutos',
            'ayuda' => 'Saltos del selector de hora y de la cuadrícula del calendario (5, 10, 15, 20 o 30 minutos).',
            'reglas' => ['required', 'integer', 'in:5,10,15,20,30'],
        ],
        'horas_correccion_bitacora' => [
            'etiqueta' => 'Plazo para corregir una bitácora sin autorización', 'unidad' => 'horas',
            'ayuda' => 'Contado desde que se registró la bitácora. Después se necesita autorización de la coordinación (0 a 720 horas).',
            'reglas' => ['required', 'integer', 'between:0,720'],
        ],
        'horas_autorizacion_remota' => [
            'etiqueta' => 'Plazo para resolver una solicitud remota', 'unidad' => 'horas',
            'ayuda' => 'Tiempo que una solicitud enviada a la coordinación espera su decisión; después expira y debe enviarse de nuevo (1 a 168 horas).',
            'reglas' => ['required', 'integer', 'between:1,168'],
        ],
    ];

    public function index()
    {
        $valores = Configuracion::whereIn('clave', array_keys(self::PARAMETROS))->pluck('valor', 'clave');

        return view('ajustes.index', [
            'areas' => AreaClinica::orderBy('nombre')->get(),
            'parametros' => collect(self::PARAMETROS)->map(fn ($def, $clave) => $def + ['clave' => $clave, 'valor' => $valores[$clave] ?? config("clinica.configuraciones.{$clave}.0")]),
            'plantillas' => PlantillaCuestionario::withCount('preguntas', 'aplicaciones')->orderBy('nombre')->orderByDesc('version')->get(),
        ]);
    }

    public function guardarArea(Request $request)
    {
        $d = $request->validate(['nombre' => ['required', 'string', 'max:80', 'unique:areas_clinicas,nombre'], 'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/']]);
        $area = AreaClinica::create($d + ['activa' => true]);
        Auditoria::registrar('crear', 'catalogos', "Área clínica agregada: {$area->nombre}", $area);

        return back()->with('exito', 'Área clínica agregada.');
    }

    public function actualizarArea(Request $request, AreaClinica $area)
    {
        $d = $request->validate(['nombre' => ['required', 'string', 'max:80', Rule::unique('areas_clinicas')->ignore($area->id)], 'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'activa' => ['nullable', 'boolean']]);
        $area->fill($d + ['activa' => $request->boolean('activa')]);
        [$antes, $despues] = Auditoria::diferencias($area);
        $area->save();
        Auditoria::registrar('actualizar', 'catalogos', "Área clínica actualizada: {$area->nombre}", $area, $antes, $despues);

        return back()->with('exito', 'Área clínica actualizada.');
    }

    public function parametros(Request $request)
    {
        $d = $request->validate(
            collect(self::PARAMETROS)->map(fn ($def) => $def['reglas'])->all(), [],
            collect(self::PARAMETROS)->map(fn ($def) => mb_strtolower($def['etiqueta']))->all(),
        );
        foreach ($d as $clave => $valor) {
            $conf = Configuracion::firstOrNew(['clave' => $clave]);
            $antes = $conf->valor;
            if ($antes != $valor) {
                $conf->fill(['valor' => (int) $valor, 'actualizado_por' => $request->user()->id])->save();
                $def = self::PARAMETROS[$clave];
                Auditoria::registrar('actualizar', 'catalogos', "Parámetro «{$def['etiqueta']}» actualizado ({$def['unidad']})", $conf, ['clave' => $clave, 'valor' => $antes], ['clave' => $clave, 'valor' => (int) $valor]);
                if ($clave === 'duracion_sesion_minutos') {
                    config(['session.lifetime' => max(30, min(60, (int) $valor))]);
                }
            }
        }

        return back()->with('exito', 'Parámetros guardados.');
    }

    public function crearPlantilla(Request $request)
    {
        $d = $request->validate(['nombre' => ['required', 'string', 'max:160'], 'descripcion' => ['nullable', 'string', 'max:2000']]);
        if (PlantillaCuestionario::where('nombre', $d['nombre'])->exists()) {
            throw ValidationException::withMessages(['nombre' => 'Ya existe un cuestionario con ese nombre; crea una nueva versión desde su detalle.']);
        }
        $p = PlantillaCuestionario::create($d + ['version' => 1, 'activa' => false, 'creada_por' => $request->user()->id]);
        Auditoria::registrar('crear', 'cuestionario', "Cuestionario inicial creado: {$p->nombre}", $p);

        return redirect()->route('ajustes.plantillas.show', $p)->with('exito', 'Cuestionario creado. Agrega sus preguntas y actívalo.');
    }

    public function plantilla(PlantillaCuestionario $plantilla)
    {
        return view('ajustes.plantilla', ['plantilla' => $plantilla->load('preguntas')->loadCount('aplicaciones'), 'tipos' => Respuestas::TIPOS]);
    }

    public function pregunta(Request $request, PlantillaCuestionario $plantilla)
    {
        $this->exigirEditable($plantilla);
        $d = $request->validate([
            'seccion' => ['nullable', 'string', 'max:120'],
            'enunciado' => ['required', 'string', 'max:2000'],
            'ayuda' => ['nullable', 'string', 'max:1000'],
            'tipo_respuesta' => ['required', Rule::in(array_keys(Respuestas::TIPOS))],
            'opciones' => ['nullable', 'string', 'max:3000', Rule::requiredIf(in_array($request->tipo_respuesta, ['opcion_unica', 'opcion_multiple']))],
            'obligatoria' => ['nullable', 'boolean'],
        ], ['opciones.required' => 'Escribe las opciones (una por línea).']);
        $plantilla->preguntas()->create([
            'seccion' => $d['seccion'] ?? null, 'enunciado' => $d['enunciado'], 'ayuda' => $d['ayuda'] ?? null,
            'tipo_respuesta' => $d['tipo_respuesta'], 'opciones' => Respuestas::opcionesDesdeTexto($d['opciones'] ?? null),
            'obligatoria' => $request->boolean('obligatoria'), 'posicion' => ($plantilla->preguntas()->max('posicion') ?? 0) + 1,
        ]);
        Auditoria::registrar('agregar_pregunta', 'cuestionario', "Pregunta agregada al cuestionario {$plantilla->nombre} v{$plantilla->version}", $plantilla);

        return back()->with('exito', 'Pregunta agregada.');
    }

    public function eliminarPregunta(PlantillaCuestionario $plantilla, PreguntaCuestionario $pregunta)
    {
        abort_unless($pregunta->plantilla_id === $plantilla->id, 404);
        $this->exigirEditable($plantilla);
        $pregunta->delete();

        return back()->with('exito', 'Pregunta eliminada.');
    }

    public function activarPlantilla(PlantillaCuestionario $plantilla)
    {
        if ($plantilla->preguntas()->doesntExist()) {
            throw ValidationException::withMessages(['plantilla' => 'Agrega al menos una pregunta antes de activar el cuestionario.']);
        }
        DB::transaction(function () use ($plantilla) {
            PlantillaCuestionario::where('activa', true)->update(['activa' => false]);
            $plantilla->update(['activa' => true]);
        });
        Auditoria::registrar('activar', 'cuestionario', "Cuestionario activo: {$plantilla->nombre} v{$plantilla->version}", $plantilla);

        return back()->with('exito', 'Este cuestionario es ahora el que se aplica a los pacientes.');
    }

    /** Una versión con aplicaciones no se modifica: se copia a una nueva versión editable. */
    public function nuevaVersion(PlantillaCuestionario $plantilla)
    {
        $nueva = DB::transaction(function () use ($plantilla) {
            $nueva = $plantilla->replicate(['activa'])->fill([
                'version' => PlantillaCuestionario::where('nombre', $plantilla->nombre)->max('version') + 1, 'activa' => false, 'creada_por' => auth()->id(),
            ]);
            $nueva->save();
            foreach ($plantilla->preguntas as $p) {
                $nueva->preguntas()->create($p->only(['seccion', 'posicion', 'enunciado', 'ayuda', 'tipo_respuesta', 'opciones', 'obligatoria']));
            }

            return $nueva;
        });
        Auditoria::registrar('nueva_version', 'cuestionario', "Nueva versión del cuestionario {$nueva->nombre}: v{$nueva->version}", $nueva);

        return redirect()->route('ajustes.plantillas.show', $nueva)->with('exito', "Versión {$nueva->version} creada. Edítala y actívala cuando esté lista.");
    }


    public function actualizarPlantilla(Request $request, PlantillaCuestionario $plantilla)
    {
        $soloVersion = PlantillaCuestionario::where('nombre', $plantilla->nombre)->count() === 1;
        $d = $request->validate([
            'nombre' => [$soloVersion ? 'required' : 'prohibited', 'string', 'max:160', Rule::unique('plantillas_cuestionario')->ignore($plantilla->id)->where(fn ($q) => $q->where('version', $plantilla->version))],
            'descripcion' => ['nullable', 'string', 'max:2000'],
        ]);
        [$antes, $despues] = Auditoria::diferencias($plantilla->fill($d));
        $plantilla->save();
        Auditoria::registrar('actualizar', 'cuestionario', "Datos del cuestionario {$plantilla->nombre} v{$plantilla->version} actualizados", $plantilla, $antes, $despues);

        return back()->with('exito', 'Datos del cuestionario actualizados.');
    }

    /** Retira el cuestionario vigente; los ya aplicados a pacientes se conservan. */
    public function suspenderPlantilla(PlantillaCuestionario $plantilla)
    {
        if (! $plantilla->activa) {
            throw ValidationException::withMessages(['plantilla' => 'Este cuestionario no está vigente.']);
        }
        $plantilla->update(['activa' => false]);
        Auditoria::registrar('suspender', 'cuestionario', "Cuestionario suspendido: {$plantilla->nombre} v{$plantilla->version}", $plantilla);

        return back()->with('exito', 'El cuestionario dejó de aplicarse. Los cuestionarios ya aplicados se conservan.');
    }

    /** Solo se elimina lo que nunca se aplicó y no está vigente. */
    public function eliminarPlantilla(PlantillaCuestionario $plantilla)
    {
        if ($plantilla->activa) {
            throw ValidationException::withMessages(['plantilla' => 'Suspende el cuestionario antes de eliminarlo.']);
        }
        if ($plantilla->aplicaciones()->exists()) {
            throw ValidationException::withMessages(['plantilla' => 'Este cuestionario ya se aplicó a pacientes y no puede eliminarse: suspéndelo para retirarlo.']);
        }
        $nombre = "{$plantilla->nombre} v{$plantilla->version}";
        $plantilla->delete();
        Auditoria::registrar('eliminar', 'cuestionario', "Cuestionario eliminado (nunca se aplicó): {$nombre}", null, ['nombre' => $nombre], null);

        return redirect()->route('ajustes.index')->with('exito', 'Cuestionario eliminado.');
    }

    private function exigirEditable(PlantillaCuestionario $plantilla): void
    {
        if ($plantilla->aplicaciones()->exists()) {
            throw ValidationException::withMessages(['plantilla' => 'Este cuestionario ya se aplicó a pacientes. Crea una nueva versión para modificarlo.']);
        }
    }
}