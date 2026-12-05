<?php

namespace App\Http\Controllers;

use App\Services\Auditoria;
use App\Services\DosFactores;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Segundo factor opcional para coordinadores, desde «Mi perfil» (decisión R8-A).
 * Activarlo, desactivarlo o regenerar códigos exige la contraseña de acceso y un código válido.
 */
class DosFactoresController extends Controller
{
    private function exigirCoordinador(Request $request): void
    {
        abort_unless($request->user()->esCoordinador(), 403, 'El segundo factor opcional está disponible para coordinadores.');
    }

    public function show(Request $request, DosFactores $dosFactores)
    {
        $this->exigirCoordinador($request);
        $yo = $request->user();
        $secreto = null;
        if (! $yo->tieneDosFactores()) {
            // Secreto propuesto: vive solo en la sesión hasta que se confirme con un código correcto.
            $secreto = $request->session()->get('dos_factores.propuesto') ?? $dosFactores->generarSecreto();
            $request->session()->put('dos_factores.propuesto', $secreto);
        }

        return view('perfil.dos-factores', [
            'yo' => $yo,
            'clave' => $secreto ? $dosFactores->claveLegible($secreto) : null,
            'enlace' => $secreto ? $dosFactores->enlaceOtpauth($yo->correo, $secreto) : null,
            'codigosNuevos' => $request->session()->get('dos_factores.codigos'),
            'restantes' => count($yo->dos_factores_recuperacion ?? []),
        ]);
    }

    public function activar(Request $request, DosFactores $dosFactores)
    {
        $this->exigirCoordinador($request);
        $yo = $request->user();
        $d = $this->validar($request);
        $secreto = $request->session()->get('dos_factores.propuesto');
        abort_unless($secreto && ! $yo->tieneDosFactores(), 409);
        $codigos = $dosFactores->activar($yo, $secreto, $d['codigo']);
        if (! $codigos) {
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto. Revisa que la hora del teléfono sea automática.']);
        }
        $request->session()->forget('dos_factores.propuesto');
        $request->session()->put('dos_factores_verificado_en', now()->getTimestamp());
        Auditoria::registrar('activar_dos_factores', 'acceso', 'Segundo factor activado', $yo);

        return redirect()->route('perfil.dos_factores')->with('dos_factores.codigos', $codigos)->with('exito', 'Segundo factor activado. Desde ahora te pediremos un código al iniciar sesión.');
    }

    public function desactivar(Request $request, DosFactores $dosFactores)
    {
        $this->exigirCoordinador($request);
        $yo = $request->user();
        $d = $this->validar($request);
        if (! $dosFactores->verificar($yo, $d['codigo']) && ! $dosFactores->usarCodigoRecuperacion($yo, $d['codigo'])) {
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto.']);
        }
        $dosFactores->desactivar($yo);
        Auditoria::registrar('desactivar_dos_factores', 'acceso', 'Segundo factor desactivado por el propio usuario', $yo);

        return redirect()->route('perfil.dos_factores')->with('exito', 'Segundo factor desactivado.');
    }

    public function codigos(Request $request, DosFactores $dosFactores)
    {
        $this->exigirCoordinador($request);
        $yo = $request->user();
        $d = $this->validar($request);
        if (! $dosFactores->verificar($yo, $d['codigo'])) {
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto.']);
        }
        $codigos = $dosFactores->regenerarCodigosRecuperacion($yo);
        Auditoria::registrar('regenerar_codigos', 'acceso', 'Códigos de recuperación regenerados', $yo);

        return redirect()->route('perfil.dos_factores')->with('dos_factores.codigos', $codigos)->with('exito', 'Códigos nuevos generados; los anteriores ya no sirven.');
    }

    private function validar(Request $request): array
    {
        $d = $request->validate(['contrasena' => ['required', 'string'], 'codigo' => ['required', 'string', 'max:20']], [], ['contrasena' => 'contraseña de acceso', 'codigo' => 'código']);
        if (! Hash::check($d['contrasena'], $request->user()->contrasena)) {
            throw ValidationException::withMessages(['contrasena' => 'La contraseña de acceso no es correcta.']);
        }

        return $d;
    }
}