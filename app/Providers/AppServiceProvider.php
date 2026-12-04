<?php

namespace App\Providers;

use App\Models\Notificacion;
use App\Models\Usuario;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        /*
         * RBAC: toda habilidad con punto ("citas.agendar") es un permiso del catálogo y se
         * resuelve contra la base de datos. Las demás habilidades ("ver", "editar"...) las
         * resuelven las Policies, que agregan reglas de pertenencia (asignado / participante).
         */
        Gate::before(function (Usuario $usuario, string $habilidad) {
            if (str_contains($habilidad, '.')) {
                return $usuario->tienePermiso($habilidad);
            }

            return null;
        });

        // La cuenta Root no existe para las rutas de la clínica: {usuario} nunca la resuelve (404).
        Route::bind('usuario', fn ($valor) => Usuario::deLaClinica()->whereKey($valor)->firstOrFail());
        // En la consola técnica las cuentas administradas son las de la clínica (nunca la propia cuenta Root).
        Route::bind('cuenta', fn ($valor) => Usuario::deLaClinica()->whereKey($valor)->firstOrFail());

        Paginator::defaultView('parciales.paginacion');

        View::composer('components.encabezado', function ($view) {
            $yo = auth()->user();
            $view->with([
                'noLeidas' => $yo ? Notificacion::where('usuario_id', $yo->id)->noLeidas()->count() : 0,
                'rolActivo' => $yo?->rolActivo(),
            ]);
        });
    }
}