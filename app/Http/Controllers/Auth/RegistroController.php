<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistroEspecialistaRequest;
use App\Models\AreaClinica;
use App\Models\Rol;
use App\Services\RegistroPersonal;
use App\Services\RegistroTemporal;
use Illuminate\Http\Request;

class RegistroController extends Controller
{
    public function create(Request $request, RegistroTemporal $temporal)
    {
        return view('auth.registro', [
            'conservados' => $temporal->conservados($request),
            'roles' => Rol::whereIn('clave', config('clinica.roles_registrables'))->orderBy('prioridad')->get(),
            'areas' => AreaClinica::activas()->get(),
        ]);
    }

    public function store(RegistroEspecialistaRequest $request, RegistroPersonal $registro, RegistroTemporal $temporal)
    {
        $documentos = [];
        foreach (array_keys(config('clinica.documentos_requeridos')) as $tipo) {
            if ($request->hasFile("documentos.$tipo")) {
                $documentos[$tipo] = $request->file("documentos.$tipo");
            }
        }
        $registro->registrar($request->validated(), $documentos, $request->file('foto'));
        $temporal->limpiar($request);

        return redirect()->route('registro.enviado');
    }

    public function enviado()
    {
        return view('auth.registro-enviado');
    }
}