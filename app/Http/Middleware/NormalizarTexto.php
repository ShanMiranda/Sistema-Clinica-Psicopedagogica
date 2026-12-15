<?php

namespace App\Http\Middleware;

use App\Support\Normalizacion;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class NormalizarTexto
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') || $request->isMethod('PUT') || $request->isMethod('PATCH')) {
            $request->merge(Normalizacion::normalizarArreglo($request->except([
                'contrasena', 'contrasena_confirmation', 'contrasena_acceso',
                'contrasena_seguridad', 'seguridad', 'password', 'password_confirmation',
                'curp', 'correo', 'email',
            ])));

            if ($request->has('correo')) {
                $request->merge(['correo' => mb_strtolower(trim((string) $request->correo), 'UTF-8')]);
            }
            if ($request->has('curp')) {
                $request->merge(['curp' => \App\Support\Curp::normalizar((string) $request->curp)]);
            }
        }

        return $next($request);
    }
}
