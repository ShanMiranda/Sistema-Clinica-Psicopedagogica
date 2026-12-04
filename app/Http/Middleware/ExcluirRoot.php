<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Separa la cuenta Root de la clínica: en las rutas clínicas, Root es llevada a su consola
 * (o recibe 403 en peticiones que no son de navegación). Así nunca ve pantallas con datos clínicos.
 */
class ExcluirRoot
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->esRoot()) {
            if ($request->isMethod('GET') && ! $request->expectsJson()) {
                return redirect()->route('sistema.panel');
            }
            abort(403, 'La cuenta Root no opera en los módulos de la clínica.');
        }

        return $next($request);
    }
}