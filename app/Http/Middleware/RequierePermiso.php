<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;


class RequierePermiso
{
    public function handle(Request $request, Closure $next, string $permisos): Response
    {
        $usuario = $request->user();
        abort_unless($usuario && $usuario->tieneAlgunPermiso(...explode('|', $permisos)), 403, 'No tienes permiso para realizar esta acción.');

        return $next($request);
    }
}