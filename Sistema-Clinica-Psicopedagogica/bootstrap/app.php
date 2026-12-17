<?php

use App\Http\Middleware\CabecerasSeguridad;
use App\Http\Middleware\NormalizarTexto;
use App\Http\Middleware\ConfirmarIdentidadRoot;
use App\Http\Middleware\ExcluirRoot;
use App\Http\Middleware\RegistroAbierto;
use App\Http\Middleware\RequierePermiso;
use App\Http\Middleware\SoloRoot;
use App\Http\Middleware\VerificarCuentaActiva;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [CabecerasSeguridad::class, NormalizarTexto::class]);
        $middleware->alias([
            'cuenta.activa' => VerificarCuentaActiva::class,
            'permiso' => RequierePermiso::class,
            'root' => SoloRoot::class,
            'root.confirmar' => ConfirmarIdentidadRoot::class,
            'clinica' => ExcluirRoot::class,
            'registro.abierto' => RegistroAbierto::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('panel'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();