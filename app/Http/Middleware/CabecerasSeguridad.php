<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad. La CSP no permite scripts en línea: todo el JavaScript vive en public/js.
 * Las fuentes se sirven desde public/fonts, por lo que no se permite ningún dominio externo.
 * Las páginas autenticadas no se guardan en caché (contienen datos personales y clínicos).
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        $respuesta->headers->set('X-Content-Type-Options', 'nosniff');
        $respuesta->headers->set('X-Frame-Options', 'DENY');
        $respuesta->headers->set('Referrer-Policy', 'same-origin');
        $respuesta->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $respuesta->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "font-src 'self' data:",
            "img-src 'self' data: blob:",
            "connect-src 'self'",
            "frame-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            // Coincide con X-Frame-Options: DENY (H-09): ninguna página puede mostrarse dentro de un marco.
            "frame-ancestors 'none'",
        ]));

        if ($request->user()) {
            $respuesta->headers->set('Cache-Control', 'no-store, private');
            $respuesta->headers->set('Pragma', 'no-cache');
        }

        return $respuesta;
    }
}