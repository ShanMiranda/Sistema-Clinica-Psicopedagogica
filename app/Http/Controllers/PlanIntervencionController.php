<?php

namespace App\Http\Controllers;

use App\Models\Paciente;
use App\Models\PlanIntervencion;
use App\Services\Archivos;
use App\Services\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;


class PlanIntervencionController extends Controller
{
    private function notaFrase(?string $nota): ?string
    {
        $nota = trim((string) $nota);
        if ($nota === '') {
            return null;
        }
        $primero = mb_strtoupper(mb_substr($nota, 0, 1, 'UTF-8'), 'UTF-8');

        return $primero.mb_strtolower(mb_substr($nota, 1, null, 'UTF-8'), 'UTF-8');
    }

    public function store(Request $request, Paciente $paciente)
    {
        $this->authorize('subirPlanIntervencion', $paciente);
        $limite = config('clinica.limites.plan_intervencion_kb');
        $request->validate([
            'plan' => ['required', 'file', 'mimes:pdf', 'max:'.$limite],
            'nota' => ['nullable', 'string', 'max:300'],
        ], [
            'plan.required' => 'Selecciona el PDF del plan de intervención.',
            'plan.mimes' => 'El plan debe ser un archivo PDF.',
            'plan.max' => 'El PDF no puede pesar más de '.($limite / 1024).' MB.',
        ]);

        $archivo = Archivos::guardar($request->file('plan'), 'planes-intervencion/'.$paciente->id, ['application/pdf']);
        $anterior = null;
        $plan = null;
        try {
            DB::transaction(function () use ($request, $paciente, $archivo, &$anterior, &$plan) {
                Paciente::whereKey($paciente->id)->lockForUpdate()->first();
                $anterior = $paciente->planVigente()->first();
                $version = (int) $paciente->planesIntervencion()->max('version') + 1;
                $anterior?->update(['vigente' => false, 'reemplazado_en' => now()]);
                $plan = PlanIntervencion::create($archivo + [
                    'paciente_id' => $paciente->id, 'version' => $version, 'subido_por' => $request->user()->id,
                    'vigente' => true, 'nota' => $this->notaFrase($request->input('nota')),
                ]);
            });
        } catch (\Throwable $e) {
            Archivos::eliminar($archivo['ruta']);
            throw $e;
        }

        $descripcion = $anterior
            ? "Plan de intervención sustituido: versión {$plan->version} (anterior: versión {$anterior->version})"
            : "Plan de intervención cargado: versión {$plan->version}";
        Auditoria::registrar($anterior ? 'sustituir_plan' : 'subir_plan', 'pacientes', $descripcion, $paciente,
            $anterior ? ['version' => $anterior->version] : null, ['version' => $plan->version]);

        return redirect()->route('pacientes.show', [$paciente, 'pestana' => 'plan'])->with('exito', 'Plan de intervención guardado como la versión vigente.');
    }

    public function ver(Request $request, Paciente $paciente, PlanIntervencion $plan)
    {
        $this->authorize('verPlanIntervencion', $paciente);
        abort_unless($plan->paciente_id === $paciente->id, 404);
        abort_unless(Storage::disk(Archivos::DISCO)->exists($plan->ruta), 404, 'El archivo no está disponible.');
        abort_unless(hash_file('sha256', Storage::disk(Archivos::DISCO)->path($plan->ruta)) === $plan->sha256, 409, 'El archivo no coincide con su registro de integridad. Avisa a la coordinación.');

        Auditoria::registrar('consultar_plan', 'pacientes', "Consulta del plan de intervención versión {$plan->version}", $paciente);

        return Archivos::entregar($plan->ruta, "plan-intervencion-v{$plan->version}.pdf", 'application/pdf', $request->boolean('descargar'));
    }
}
