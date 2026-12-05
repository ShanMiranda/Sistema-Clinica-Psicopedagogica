<?php

namespace App\Http\Controllers;

use App\Models\CuestionarioInicial;
use App\Models\Paciente;
use App\Models\PlantillaCuestionario;
use App\Services\Auditoria;
use App\Support\Respuestas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cuestionario psicopedagógico inicial (pre-diagnóstico, RF07). Las preguntas se configuran en Ajustes;
 * el sistema no incluye preguntas precargadas.
 */
class CuestionarioController extends Controller
{
    public function create(Paciente $paciente)
    {
        $this->authorize('registrarCuestionario', $paciente);
        $plantilla = PlantillaCuestionario::activa();
        if (! $plantilla || $plantilla->preguntas->isEmpty()) {
            return redirect()->route('pacientes.show', [$paciente, 'pestana' => 'cuestionario'])
                ->with('aviso', 'Todavía no hay un cuestionario inicial configurado. La coordinación puede definirlo en Ajustes.');
        }

        return view('pacientes.cuestionario-form', ['paciente' => $paciente, 'plantilla' => $plantilla, 'cuestionario' => null, 'respuestas' => []]);
    }

    public function store(Request $request, Paciente $paciente)
    {
        $this->authorize('registrarCuestionario', $paciente);
        $plantilla = PlantillaCuestionario::with('preguntas')->findOrFail($request->validate(['plantilla_id' => ['required', 'integer']])['plantilla_id']);
        abort_unless($plantilla->activa, 422, 'El cuestionario seleccionado ya no está activo.');
        $cuestionario = new CuestionarioInicial(['paciente_id' => $paciente->id, 'plantilla_id' => $plantilla->id, 'registrado_por' => $request->user()->id]);

        return $this->guardar($request, $cuestionario, $plantilla, $paciente);
    }

    public function show(Request $request, CuestionarioInicial $cuestionario)
    {
        $this->authorize('verClinico', $cuestionario->paciente);
        $cuestionario->load('plantilla.preguntas', 'respuestas', 'registrador.perfil', 'paciente');
        Auditoria::registrar('consultar', 'cuestionario', "Consulta del cuestionario inicial de {$cuestionario->paciente->folio}", $cuestionario);

        return view('pacientes.cuestionario-show', ['cuestionario' => $cuestionario, 'respuestas' => $cuestionario->respuestas->pluck('respuesta', 'pregunta_id')]);
    }

    public function edit(CuestionarioInicial $cuestionario)
    {
        $this->authorize('registrarCuestionario', $cuestionario->paciente);
        abort_if($cuestionario->estado === 'completado', 403, 'Un cuestionario completado ya no se modifica.');
        $cuestionario->load('plantilla.preguntas', 'respuestas');

        return view('pacientes.cuestionario-form', [
            'paciente' => $cuestionario->paciente, 'plantilla' => $cuestionario->plantilla, 'cuestionario' => $cuestionario,
            'respuestas' => $cuestionario->respuestas->pluck('respuesta', 'pregunta_id')->all(),
        ]);
    }

    public function update(Request $request, CuestionarioInicial $cuestionario)
    {
        $this->authorize('registrarCuestionario', $cuestionario->paciente);
        abort_if($cuestionario->estado === 'completado', 403);

        return $this->guardar($request, $cuestionario, $cuestionario->plantilla()->with('preguntas')->first(), $cuestionario->paciente);
    }

    private function guardar(Request $request, CuestionarioInicial $c, PlantillaCuestionario $plantilla, Paciente $paciente)
    {
        $general = $request->validate([
            'aplicado_en' => ['required', 'date', 'before_or_equal:today'],
            'informante' => ['nullable', 'string', 'max:160'],
            'accion' => ['required', 'in:borrador,completar'],
        ]);
        $completar = $general['accion'] === 'completar';
        $respuestas = Respuestas::validar($plantilla->preguntas, $request->input('respuestas', []), $completar);

        DB::transaction(function () use ($c, $general, $completar, $respuestas, $plantilla, $paciente) {
            $c->fill(['aplicado_en' => $general['aplicado_en'], 'informante' => $general['informante'] ?? null]);
            if ($completar) {
                $c->estado = 'completado';
                $c->completado_en = now();
            }
            $c->save();
            foreach ($plantilla->preguntas as $p) {
                $c->respuestas()->updateOrCreate(['pregunta_id' => $p->id], ['respuesta' => $respuestas[$p->id] ?? null]);
            }
            if ($completar && ! $paciente->cuestionario_completado) {
                $paciente->forceFill(['cuestionario_completado' => true])->save();
            }
            Auditoria::registrar($completar ? 'completar' : 'guardar_borrador', 'cuestionario', "Cuestionario inicial de {$paciente->folio} (".($completar ? 'completado' : 'borrador').')', $c);
        });

        return redirect()->route('pacientes.show', [$paciente, 'pestana' => 'cuestionario'])
            ->with('exito', $completar ? 'Cuestionario completado y asociado al expediente.' : 'Borrador del cuestionario guardado.');
    }
}