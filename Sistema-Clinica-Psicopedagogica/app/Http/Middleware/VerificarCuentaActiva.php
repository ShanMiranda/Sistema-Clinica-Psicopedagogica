<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;


class VerificarCuentaActiva
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && $usuario->estado !== 'activa') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Tu cuenta no está activa.'], 401)
                : redirect()->route('login')->with('error', 'Tu cuenta no está activa. Comunícate con la coordinación.');
        }

        
        if ($usuario && ! $usuario->esRoot() && ! $request->routeIs('cuenta.*', 'logout')) {
            if ($usuario->debe_cambiar_contrasena) {
                return redirect()->route('cuenta.contrasena');
            }
            if ($usuario->esCoordinador() && ! $usuario->contrasena_seguridad) {
                return redirect()->route('cuenta.seguridad');
            }
        }

        return $next($request);
    }
}