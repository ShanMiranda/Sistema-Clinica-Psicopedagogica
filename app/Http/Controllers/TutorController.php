<?php

namespace App\Http\Controllers;

use App\Models\Paciente;
use App\Models\Tutor;
use App\Services\Pacientes;
use Illuminate\Http\Request;

class TutorController extends Controller
{
    private function reglas(): array
    {
        $tel = 'regex:/^[0-9 +()-]{8,20}$/';

        return [
            'nombre' => ['required', 'string', 'max:80'], 'apellido_paterno' => ['required', 'string', 'max:80'],
            'apellido_materno' => ['nullable', 'string', 'max:80'], 'parentesco' => ['required', 'string', 'max:40'],
            'telefono_celular' => ['required', $tel], 'telefono_casa' => ['nullable', $tel], 'correo' => ['nullable', 'email', 'max:160'],
            'direccion' => ['nullable', 'string', 'max:500'], 'contacto_adicional' => ['nullable', 'string', 'max:500'],
            'es_principal' => ['nullable', 'boolean'], 'es_contacto_emergencia' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Búsqueda de tutores ya registrados (H-06) por nombre o teléfono, limitada a los tutores de
     * pacientes que el usuario puede consultar. Sirve para vincular hermanos sin duplicar al tutor.
     */
    public function buscar(Request $request)
    {
        $q = trim((string) $request->get('q'));
        $digitos = Tutor::soloDigitos($q);
        if (mb_strlen($q) < 3) {
            return response()->json(['tutores' => []]);
        }
        $tutores = Tutor::visiblesPara($request->user())
            ->where(function ($w) use ($q, $digitos) {
                $w->whereRaw("(nombre || ' ' || apellido_paterno || ' ' || coalesce(apellido_materno,'')) ilike ?", ["%{$q}%"]);
                if (strlen($digitos) >= 4) {
                    $w->orWhereRaw("regexp_replace(telefono_celular, '\\D', '', 'g') like ?", ["%{$digitos}%"]);
                }
            })
            ->with(['pacientes' => fn ($p) => $p->visiblesPara($request->user())->select('pacientes.id', 'folio', 'nombre', 'apellido_paterno', 'apellido_materno')])
            ->orderBy('apellido_paterno')->limit(8)->get();

        return response()->json(['tutores' => $tutores->map(fn ($t) => [
            'id' => $t->id, 'nombre' => $t->nombre_completo, 'telefono' => $t->telefono_celular, 'correo' => $t->correo,
            'pacientes' => $t->pacientes->map(fn ($p) => "{$p->nombre_completo} ({$p->folio})")->values(),
        ])]);
    }

    /** Vincula un tutor ya registrado al expediente, con su parentesco respecto a este paciente. */
    public function vincular(Request $request, Paciente $paciente, Pacientes $servicio)
    {
        $this->authorize('editar', $paciente);
        $d = $request->validate([
            'tutor_id' => ['required', 'integer'], 'parentesco' => ['required', 'string', 'max:40'],
            'es_principal' => ['nullable', 'boolean'], 'es_contacto_emergencia' => ['nullable', 'boolean'],
        ], ['tutor_id.required' => 'Elige un tutor de la búsqueda.']);
        $servicio->vincularTutor($paciente, $d, $request->user());

        return redirect()->route('pacientes.show', [$paciente, 'pestana' => 'tutores'])->with('exito', 'Tutor vinculado al expediente.');
    }

    public function store(Request $request, Paciente $paciente, Pacientes $servicio)
    {
        $this->authorize('editar', $paciente);
        $servicio->agregarTutor($paciente, $request->validate($this->reglas()), $request->user());

        return redirect()->route('pacientes.show', [$paciente, 'pestana' => 'tutores'])->with('exito', 'Tutor agregado.');
    }

    public function update(Request $request, Paciente $paciente, Tutor $tutor, Pacientes $servicio)
    {
        $this->authorize('editar', $paciente);
        abort_unless($paciente->tutores()->whereKey($tutor->id)->exists(), 404);
        $servicio->actualizarTutor($paciente, $tutor, $request->validate($this->reglas() + ['confirmar_compartido' => ['nullable', 'boolean']]));

        return redirect()->route('pacientes.show', [$paciente, 'pestana' => 'tutores'])->with('exito', 'Tutor actualizado.');
    }

    public function destroy(Paciente $paciente, Tutor $tutor, Pacientes $servicio)
    {
        $this->authorize('editar', $paciente);
        abort_unless($paciente->tutores()->whereKey($tutor->id)->exists(), 404);
        $servicio->desvincularTutor($paciente, $tutor);

        return redirect()->route('pacientes.show', [$paciente, 'pestana' => 'tutores'])->with('exito', 'Tutor desvinculado del expediente.');
    }
}