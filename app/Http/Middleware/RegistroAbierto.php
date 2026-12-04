<?php

namespace App\Http\Middleware;

use App\Models\Configuracion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Configuración global (Root): si el registro público está cerrado, no se muestran ni aceptan solicitudes. */
class RegistroAbierto
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Configuracion::valor('registro_publico_activo', true)) {
            return response()->view('auth.registro-cerrado', [], $request->isMethod('GET') ? 200 : 403);
        }

        return $next($request);
    }
}