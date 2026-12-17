<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;


class ConfirmarIdentidadRoot
{
    public const VIGENCIA_SEGUNDOS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        $confirmado = (int) $request->session()->get('sistema.confirmado_en', 0);
        if (now()->getTimestamp() - $confirmado > self::VIGENCIA_SEGUNDOS) {
            $volver = $request->isMethod('GET') ? $request->fullUrl() : url()->previous();
            $request->session()->put('sistema.volver', $volver);

            return redirect()->route('sistema.confirmar')
                ->with('aviso', 'Esta acción es crítica: confirma tu contraseña y tu código de verificación y vuelve a realizarla.');
        }

        return $next($request);
    }
}