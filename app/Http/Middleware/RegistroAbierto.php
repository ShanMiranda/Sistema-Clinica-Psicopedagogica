<?php

namespace App\Http\Middleware;

use App\Models\Configuracion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;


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