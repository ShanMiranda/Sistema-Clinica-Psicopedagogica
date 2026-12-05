<?php

namespace App\Http\Controllers;

use App\Models\AreaClinica;
use App\Models\PreguntaPrueba;
use App\Models\Prueba;
use App\Services\Auditoria;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Catálogo de pruebas (Catalogo_pruebas). Preparado para cargar los instrumentos que la clínica proporcione. */
class PruebaController extends Controller
{
    private function reglas(?Prueba $p = null): array
    {
        return [
            'codigo' => ['required', 'string', 'max:40', Rule::unique('catalogo_pruebas')->where(fn ($q) => $q->where('version', request('version', 1)))->ignore($p?->id)],
            'version' => ['required', 'integer', 'min:1'],
            'nombre' => ['required', 'string', 'max:160'],
            'descripcion' => ['nullable', 'string', 'max:3000'],
            'instrucciones' => ['nullable', 'string', 'max:10000'],
            'area_clinica_id' => ['nullable', 'integer', 'exists:areas_clinicas,id'],
            'edad_minima_meses' => ['nullable', 'integer', 'min:0'],
            'edad_maxima_meses' => ['nullable', 'integer', 'gte:edad_minima_meses'],
            'activa' => ['nullable', 'boolean'],
        ];
    }

    public function index()
    {
        return view('evaluaciones.pruebas', ['pruebas' => Prueba::with('area')->withCount('preguntas', 'evaluaciones')->orderBy('nombre')->get(), 'areas' => AreaClinica::activas()->get()]);
    }

    public function store(Request $request)
    {
        $p = Prueba::create($request->validate($this->reglas()) + ['activa' => false]);
        Auditoria::registrar('crear', 'evaluaciones', "Prueba agregada al catálogo: {$p->nombre}", $p);

        return redirect()->route('pruebas.show', $p)->with('exito', 'Prueba creada. Agrega sus preguntas y actívala cuando esté lista.');
    }

    public function show(Prueba $prueba)
    {
        return view('evaluaciones.prueba', ['prueba' => $prueba->load('preguntas', 'area')->loadCount('evaluaciones'), 'areas' => AreaClinica::activas()->get(), 'tipos' => Respuestas::TIPOS]);
    }

    public function update(Request $request, Prueba $prueba)
    {
        $datos = $request->validate($this->reglas($prueba));
        $datos['activa'] = $request->boolean('activa');
        $prueba->fill($datos);
        [$antes, $despues] = Auditoria::diferencias($prueba);
        $prueba->save();
        Auditoria::registrar('actualizar', 'evaluaciones', "Actualización de la prueba {$prueba->nombre}", $prueba, $antes, $despues);

        return back()->with('exito', 'Prueba actualizada.');
    }

    public function pregunta(Request $request, Prueba $prueba)
    {
        $this->exigirSinAplicaciones($prueba);
        $d = $request->validate([
            'enunciado' => ['required', 'string', 'max:2000'],
            'tipo_respuesta' => ['required', Rule::in(array_keys(Respuestas::TIPOS))],
            'opciones' => ['nullable', 'string', 'max:3000', Rule::requiredIf(in_array($request->tipo_respuesta, ['opcion_unica', 'opcion_multiple']))],
            'obligatoria' => ['nullable', 'boolean'],
        ]);
        $prueba->preguntas()->create([
            'enunciado' => $d['enunciado'], 'tipo_respuesta' => $d['tipo_respuesta'], 'opciones' => Respuestas::opcionesDesdeTexto($d['opciones'] ?? null),
            'obligatoria' => $request->boolean('obligatoria'), 'posicion' => ($prueba->preguntas()->max('posicion') ?? 0) + 1,
        ]);

        return back()->with('exito', 'Pregunta agregada.');
    }

    public function eliminarPregunta(Prueba $prueba, PreguntaPrueba $pregunta)
    {
        abort_unless($pregunta->prueba_id === $prueba->id, 404);
        $this->exigirSinAplicaciones($prueba);
        $pregunta->delete();

        return back()->with('exito', 'Pregunta eliminada.');
    }

    private function exigirSinAplicaciones(Prueba $prueba): void
    {
        if ($prueba->evaluaciones()->exists()) {
            throw ValidationException::withMessages(['prueba' => 'La prueba ya se aplicó a pacientes: crea una nueva versión para modificar sus preguntas.']);
        }
    }
}