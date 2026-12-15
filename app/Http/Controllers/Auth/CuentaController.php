<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Cambio de contraseña (obligatorio tras un alta directa o restablecimiento) y
 * definición de la contraseña de seguridad del coordinador.
 */
class CuentaController extends Controller
{
    public function contrasena()
    {
        return view('auth.cuenta-contrasena');
    }

    public function guardarContrasena(Request $request)
    {
        $usuario = $request->user();
        $datos = $request->validate([
            'actual' => ['required', 'string'],
            'nueva' => ['required', 'confirmed', Password::min(10)->letters()->numbers(), 'different:actual'],
        ], [], ['actual' => 'contraseña actual', 'nueva' => 'nueva contraseña']);

        if (! Hash::check($datos['actual'], $usuario->contrasena)) {
            throw ValidationException::withMessages(['actual' => 'La contraseña actual no es correcta.']);
        }
        $usuario->contrasena = $datos['nueva'];
        $usuario->debe_cambiar_contrasena = false;
        $usuario->save();
        Auditoria::registrar('cambiar_contrasena', 'acceso', 'Cambio de contraseña de acceso', $usuario);

        return redirect()->route('panel')->with('exito', 'Tu contraseña se actualizó.');
    }

    public function seguridad(Request $request)
    {
        abort_unless($request->user()->esCoordinador(), 403);

        return view('auth.cuenta-seguridad');
    }

    public function guardarSeguridad(Request $request)
    {
        $usuario = $request->user();
        abort_unless($usuario->esCoordinador(), 403);
        $datos = $request->validate([
            'contrasena_acceso' => ['required', 'string'],
            'seguridad' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ], [], ['contrasena_acceso' => 'contraseña de acceso', 'seguridad' => 'contraseña de seguridad']);

        if (! Hash::check($datos['contrasena_acceso'], $usuario->contrasena)) {
            throw ValidationException::withMessages(['contrasena_acceso' => 'La contraseña de acceso no es correcta.']);
        }
        if (Hash::check($datos['seguridad'], $usuario->contrasena)) {
            throw ValidationException::withMessages(['seguridad' => 'La contraseña de seguridad debe ser distinta de la contraseña de acceso.']);
        }
        $nueva = ! $usuario->contrasena_seguridad;
        $usuario->contrasena_seguridad = $datos['seguridad'];
        $usuario->contrasena_seguridad_definida_en = now();
        $usuario->save();
        Auditoria::registrar($nueva ? 'definir_seguridad' : 'cambiar_seguridad', 'acceso', 'Contraseña de seguridad del coordinador '.($nueva ? 'definida' : 'actualizada'), $usuario);

        return redirect()->route($nueva ? 'panel' : 'perfil.show')->with('exito', 'Tu contraseña de seguridad quedó registrada.');
    }
}