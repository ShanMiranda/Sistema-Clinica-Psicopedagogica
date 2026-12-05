<?php

namespace App\Http\Controllers;

use App\Models\Diagnostico;
use App\Models\Evaluacion;
use App\Models\Paciente;
use App\Models\Prueba;
use App\Services\Auditoria;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Estructura de evaluaciones psicopedagógicas (segunda etapa). Permite aplicar pruebas
 * del catálogo, capturar respuestas y resultados, y emitir diagnósticos con área de canalización.
 * No contiene pruebas, puntuaciones ni criterios precargados.
 */
class EvaluacionController extends Controller
{
    public function create(Paciente $paciente)
    {
        $this->authorize('aplicarEvaluacion', $paciente);

        return view('evaluaciones.create', ['paciente' => $paciente, 'pruebas' => Prueba::where('activa', true)->orderBy('nombre')->get()]);
    }

    public function store(Request $request, Paciente $paciente)
    {
        $this->authorize('aplicarEvaluacion', $paciente);
        $datos = $request->validate(['prueba_id' => ['required', Rule::exists('catalogo_pruebas', 'id')->where('activa', true)]]);
        $evaluacion = Evaluacion::create(['paciente_id' => $paciente->id, 'prueba_id' => $datos['prueba_id'], 'aplicada_por' => $request->user()->id, 'estado' => 'pendiente']);
        Auditoria::registrar('crear', 'evaluaciones', "Evaluación programada para {$paciente->folio}", $evaluacion);

        return redirect()->route('evaluaciones.show', $evaluacion)->with('exito', 'Evaluación creada en estado pendiente.');
    }

    public function show(Request $request, Evaluacion $evaluacion)
    {
        $this->authorize('verClinico', $evaluacion->paciente);
        $evaluacion->load('prueba.preguntas', 'prueba.secciones', 'respuestas', 'resultados', 'paciente', 'aplicador.perfil');

        return view('evaluaciones.show', [
            'evaluacion' => $evaluacion,
            'respuestas' => $evaluacion->respuestas->pluck('respuesta', 'pregunta_prueba_id')->all(),
            'puedeEditar' => $request->user()->can('aplicarEvaluacion', $evaluacion->paciente) && $evaluacion->estado !== 'finalizada',
        ]);
    }

    public function update(Request $request, Evaluacion $evaluacion)
    {
        $this->authorize('aplicarEvaluacion', $evaluacion->paciente);
        abort_if($evaluacion->estado === 'finalizada', 403, 'La evaluación está finalizada.');
        $datos = $request->validate(['estado' => ['required', 'in:pendiente,en_proceso,finalizada'], 'notas_profesionales' => ['nullable', 'string', 'max:10000']]);
        $evaluacion->load('prueba.preguntas');
        $respuestas = Respuestas::validar($evaluacion->prueba->preguntas, $request->input('respuestas', []), $datos['estado'] === 'finalizada');

        DB::transaction(function () use ($evaluacion, $datos, $respuestas) {
            $anterior = $evaluacion->estado;
            $evaluacion->fill([
                'estado' => $datos['estado'],
                'notas_profesionales' => $datos['notas_profesionales'] ?? null,
                'iniciada_en' => $evaluacion->iniciada_en ?? ($datos['estado'] !== 'pendiente' ? now() : null),
                'finalizada_en' => $datos['estado'] === 'finalizada' ? now() : null,
            ])->save();
            foreach ($evaluacion->prueba->preguntas as $p) {
                $evaluacion->respuestas()->updateOrCreate(['pregunta_prueba_id' => $p->id], ['respuesta' => $respuestas[$p->id] ?? null]);
            }
            Auditoria::registrar('actualizar', 'evaluaciones', "Evaluación #{$evaluacion->id}: {$anterior} → {$datos['estado']}", $evaluacion, ['estado' => $anterior], ['estado' => $datos['estado']]);
        });

        return back()->with('exito', 'Evaluación guardada.');
    }

    /** Captura manual de resultados (escala/subescala, puntaje e interpretación del especialista). */
    public function resultado(Request $request, Evaluacion $evaluacion)
    {
        $this->authorize('aplicarEvaluacion', $evaluacion->paciente);
        abort_if($evaluacion->estado === 'finalizada', 403);
        $datos = $request->validate([
            'clave_resultado' => ['required', 'string', 'max:80'],
            'puntaje' => ['nullable', 'numeric', 'between:-99999999,99999999'],
            'interpretacion' => ['nullable', 'string', 'max:5000'],
        ]);
        $evaluacion->resultados()->updateOrCreate(['clave_resultado' => $datos['clave_resultado']], $datos);
        Auditoria::registrar('resultado', 'evaluaciones', "Resultado «{$datos['clave_resultado']}» registrado en la evaluación #{$evaluacion->id}", $evaluacion);

        return back()->with('exito', 'Resultado registrado.');
    }

    public function diagnosticoCreate(Paciente $paciente)
    {
        $this->authorize('aplicarEvaluacion', $paciente);

        return view('evaluaciones.diagnostico', ['paciente' => $paciente, 'evaluaciones' => $paciente->evaluaciones()->with('prueba')->where('estado', 'finalizada')->get()]);
    }

    public function diagnosticoStore(Request $request, Paciente $paciente)
    {
        $this->authorize('aplicarEvaluacion', $paciente);
        $datos = $request->validate([
            'fecha_diagnostico' => ['required', 'date', 'before_or_equal:today'],
            'conclusion_diagnostica' => ['required', 'string', 'max:10000'],
            'area_canalizacion' => ['nullable', 'string', 'max:160'],
            'observaciones' => ['nullable', 'string', 'max:10000'],
            'evaluaciones' => ['nullable', 'array'],
            'evaluaciones.*' => ['integer', Rule::exists('evaluaciones', 'id')->where('paciente_id', $paciente->id)],
        ]);
        DB::transaction(function () use ($datos, $paciente, $request) {
            $d = Diagnostico::create(collect($datos)->except('evaluaciones')->all() + ['paciente_id' => $paciente->id, 'usuario_id' => $request->user()->id]);
            $d->evaluaciones()->sync($datos['evaluaciones'] ?? []);
            Auditoria::registrar('crear', 'evaluaciones', "Diagnóstico registrado para {$paciente->folio}", $d);
        });

        return redirect()->route('pacientes.show', [$paciente, 'pestana' => 'evaluaciones'])->with('exito', 'Diagnóstico registrado.');
    }
}