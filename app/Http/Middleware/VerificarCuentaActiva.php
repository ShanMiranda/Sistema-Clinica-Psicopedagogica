<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Revalida en cada petición que la cuenta siga activa (una suspensión surte efecto
 * de inmediato) y obliga a completar los pasos de seguridad pendientes.
 */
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

        // La cuenta Root no pasa por estos pasos: su contraseña y su segundo factor se definen en la consola del servidor.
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