<?php

namespace App\Http\Controllers;

use App\Models\AreaClinica;
use App\Models\Paciente;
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
            'codigo' => ['required', 'string', 'regex:/^\d{1,14}$/', 'max:14', Rule::unique('catalogo_pruebas')->where(fn ($q) => $q->where('version', request('version', 1)))->ignore($p?->id)],
            'version' => ['required', 'integer', 'min:1'],
            'nombre' => ['required', 'string', 'max:160'],
            'descripcion' => ['nullable', 'string', 'max:3000'],
            'instrucciones' => ['nullable', 'string', 'max:10000'],
            'area_clinica_id' => ['nullable', 'integer', 'exists:areas_clinicas,id'],
            'edad_minima_meses' => ['nullable', 'integer', 'min:0'],
            'edad_maxima_meses' => ['nullable', 'integer', 'gte:edad_minima_meses'],
        ];
    }

    private function gestiona(Request $request): bool
    {
        return $request->user()->tienePermiso('evaluaciones.catalogo');
    }

    public function index(Request $request)
    {
        $gestiona = $this->gestiona($request);
        $pruebas = Prueba::with('area')->withCount('preguntas', 'evaluaciones')
            // Quien solo aplica ve las pruebas vigentes, con búsqueda y filtro por área.
            ->when(! $gestiona, fn ($q) => $q->where('activa', true))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nombre', 'ilike', '%'.$request->q.'%')->orWhere('codigo', 'ilike', '%'.$request->q.'%')))
            ->when($request->filled('area'), fn ($q) => $q->where('area_clinica_id', $request->area))
            ->orderBy('nombre')->get();

        return view('evaluaciones.pruebas', ['pruebas' => $pruebas, 'areas' => AreaClinica::activas()->get(), 'gestiona' => $gestiona]);
    }

    public function store(Request $request)
    {
        $p = Prueba::create($request->validate($this->reglas()) + ['activa' => false]);
        Auditoria::registrar('crear', 'evaluaciones', "Instrumento agregado al catálogo: {$p->nombre}", $p);

        return redirect()->route('pruebas.show', $p)->with('exito', 'Instrumento creado. Agrega sus preguntas y actívalo cuando esté listo.');
    }

    public function show(Request $request, Prueba $prueba)
    {
        $gestiona = $this->gestiona($request);
        // Quien solo aplica no ve pruebas en preparación ni suspendidas.
        abort_unless($gestiona || $prueba->activa, 404);

        $pacientes = collect();
        if (! $gestiona) {
            $yo = $request->user();
            $pacientes = Paciente::visiblesPara($yo)->where('estado_expediente', 'activo')->orderBy('nombre')->limit(200)->get()
                ->filter(fn ($p) => $yo->can('aplicarEvaluacion', $p))->values();
        }

        return view('evaluaciones.prueba', [
            'prueba' => $prueba->load('preguntas', 'area')->loadCount('evaluaciones'),
            'areas' => AreaClinica::activas()->get(), 'tipos' => Respuestas::TIPOS,
            'gestiona' => $gestiona, 'pacientes' => $pacientes,
        ]);
    }


     public function update(Request $request, Prueba $prueba)
    {
        $datos = $request->validate($this->reglas($prueba));
        $prueba->fill($datos);
        [$antes, $despues] = Auditoria::diferencias($prueba);
        $prueba->save();
        Auditoria::registrar('actualizar', 'evaluaciones', "Actualización del instrumento {$prueba->nombre}", $prueba, $antes, $despues);

        return back()->with('exito', 'Datos del instrumento actualizados.');
    }

    public function activar(Prueba $prueba)
    {
        if ($prueba->preguntas()->doesntExist()) {
            throw ValidationException::withMessages(['prueba' => 'Agrega al menos una pregunta antes de activar el instrumento.']);
        }
        $prueba->update(['activa' => true]);
        Auditoria::registrar('activar', 'evaluaciones', "Instrumento activo para aplicar: {$prueba->nombre}", $prueba);

        return back()->with('exito', 'El instrumento ya está disponible para aplicar.');
    }


    public function suspender(Prueba $prueba)
    {
        $prueba->update(['activa' => false]);
        Auditoria::registrar('suspender', 'evaluaciones', "Instrumento suspendido: {$prueba->nombre}", $prueba);

        return back()->with('exito', 'El instrumento dejó de ofrecerse para aplicar. Sus resultados anteriores se conservan.');
    }

    public function destroy(Prueba $prueba)
    {
        if ($prueba->activa) {
            throw ValidationException::withMessages(['prueba' => 'Suspende el instrumento antes de eliminarlo.']);
        }
        if (! $prueba->puedeEliminarse()) {
            throw ValidationException::withMessages(['prueba' => 'Este instrumento ya se aplicó a pacientes y no puede eliminarse: suspéndelo para retirarlo del catálogo.']);
        }
        $nombre = $prueba->nombre;
        $prueba->delete();
        Auditoria::registrar('eliminar', 'evaluaciones', "Instrumento eliminado del catálogo (nunca se aplicó): {$nombre}", null, ['nombre' => $nombre], null);

        return redirect()->route('pruebas.index')->with('exito', 'Instrumento eliminado del catálogo.');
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