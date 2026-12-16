<?php

namespace App\Http\Controllers;

use App\Models\AreaClinica;
use App\Models\Configuracion;
use App\Services\Agenda;
use Illuminate\Http\Request;

class CalendarioController extends Controller
{
    public function __invoke(Request $request, Agenda $agenda)
    {
        $yo = $request->user();

        return view('citas.calendario', [
            'areas' => AreaClinica::activas()->get(),
            'especialistas' => $agenda->especialistas(),
            'puedeAgendar' => $yo->tienePermiso('citas.agendar'),
            'esClinico' => $yo->tienePracticaClinica(),
            'puedeVerGeneral' => $yo->tienePermiso('calendario.general'),
            'config' => [
                'duracion' => (int) Configuracion::valor('duracion_sesion_minutos', 60),
                'intervalo' => (int) Configuracion::valor('intervalo_calendario_minutos', 15),
                'usuario' => $yo->id,
            ],
        ]);
    }
}