<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;


class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        $disposicion = trim($respuesta->headers->get('Content-Disposition', ''));
        $esPdfEnLinea = strtolower(trim(explode(';', $respuesta->headers->get('Content-Type', ''), 2)[0])) === 'application/pdf'
            && preg_match('/^inline(?:;|$)/i', $disposicion) === 1;

        $respuesta->headers->set('X-Content-Type-Options', 'nosniff');
        $respuesta->headers->set('X-Frame-Options', $esPdfEnLinea ? 'SAMEORIGIN' : 'DENY');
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
            $esPdfEnLinea ? "frame-ancestors 'self'" : "frame-ancestors 'none'",
        ]));

        if ($request->user()) {
            $respuesta->headers->set('Cache-Control', 'no-store, private');
            $respuesta->headers->set('Pragma', 'no-cache');
        }

        return $respuesta;
    }
}