<?php

namespace App\Http\Middleware;

use App\Models\Configuracion;
use App\Services\Auditoria;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consola técnica (/sistema): solo la cuenta Root, con el segundo factor verificado en esta sesión
 * y sin superar el tiempo de inactividad configurado (15 min por omisión). Un Coordinador recibe 403.
 */
class SoloRoot
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if (! $usuario?->esRoot()) {
            if ($usuario) {
                Auditoria::registrar('acceso_denegado', 'sistema', 'Intento de abrir la consola técnica sin ser Root', null, null, ['ruta' => $request->path()], null, null, $usuario, 'denegado');
            }
            abort(403, 'La consola técnica es exclusiva de la cuenta Root.');
        }
        if (! $request->session()->get('dos_factores_verificado_en')) {
            return $this->cerrar($request, 'Vuelve a iniciar sesión con tu segundo factor.');
        }

        $limite = max(5, (int) Configuracion::valor('root_inactividad_minutos', 15)) * 60;
        $ultima = (int) $request->session()->get('sistema.ultima_actividad', 0);
        if ($ultima && now()->getTimestamp() - $ultima > $limite) {
            Auditoria::registrar('logout', 'acceso', 'Cierre de sesión Root por inactividad', $usuario);

            return $this->cerrar($request, 'La sesión técnica se cerró por inactividad.');
        }
        $request->session()->put('sistema.ultima_actividad', now()->getTimestamp());

        return $next($request);
    }

    private function cerrar(Request $request, string $mensaje): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('aviso', $mensaje);
    }
}