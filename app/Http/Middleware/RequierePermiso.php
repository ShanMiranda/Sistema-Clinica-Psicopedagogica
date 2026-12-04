<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso en rutas: ->middleware('permiso:citas.agendar') o 'permiso:pacientes.ver_todos|pacientes.ver_asignados'
 * (cualquiera de los permisos listados es suficiente).
 */
class RequierePermiso
{
    public function handle(Request $request, Closure $next, string $permisos): Response
    {
        $usuario = $request->user();
        abort_unless($usuario && $usuario->tieneAlgunPermiso(...explode('|', $permisos)), 403, 'No tienes permiso para realizar esta acción.');

        return $next($request);
    }
}