<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\AuditoriaMovimiento;
use App\Services\Auditoria;
use App\Services\DosFactores;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** «Mi cuenta Root» y reconfirmación de identidad para las acciones críticas. */
class CuentaController extends Controller
{
    public function show(Request $request)
    {
        $yo = $request->user();

        return view('sistema.cuenta', [
            'yo' => $yo,
            'codigosRestantes' => count($yo->dos_factores_recuperacion ?? []),
            'sesiones' => DB::table('sessions')->where('user_id', $yo->id)->count(),
            'historial' => AuditoriaMovimiento::where('usuario_id', $yo->id)->where('modulo', 'acceso')->latest('created_at')->limit(10)->get(),
            'codigosNuevos' => $request->session()->get('sistema.codigos_nuevos'),
        ]);
    }

    public function confirmar()
    {
        return view('sistema.confirmar');
    }

    /** Contraseña + código TOTP (o de recuperación). Vale 5 minutos para acciones críticas. */
    public function confirmarGuardar(Request $request, DosFactores $dosFactores)
    {
        $yo = $request->user();
        $d = $request->validate(['contrasena' => ['required', 'string'], 'codigo' => ['required', 'string', 'max:20']], [], ['contrasena' => 'contraseña', 'codigo' => 'código']);
        $codigoValido = preg_match('/^\s*\d{6}\s*$/', $d['codigo']) ? $dosFactores->verificar($yo, $d['codigo']) : $dosFactores->usarCodigoRecuperacion($yo, $d['codigo']);
        if (! Hash::check($d['contrasena'], $yo->contrasena) || ! $codigoValido) {
            Auditoria::registrar('confirmar_identidad', 'sistema', 'Reconfirmación de identidad fallida', $yo, null, null, null, null, $yo, 'fallo');
            throw ValidationException::withMessages(['codigo' => 'La contraseña o el código no son correctos.']);
        }
        $request->session()->put('sistema.confirmado_en', now()->getTimestamp());
        Auditoria::registrar('confirmar_identidad', 'sistema', 'Identidad reconfirmada para acciones críticas', $yo);

        return redirect()->to($request->session()->pull('sistema.volver', route('sistema.panel')))
            ->with('exito', 'Identidad confirmada durante 5 minutos. Ya puedes realizar la acción.');
    }

    public function contrasena(Request $request)
    {
        $yo = $request->user();
        $d = $request->validate([
            'actual' => ['required', 'string'],
            'nueva' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()->symbols(), 'different:actual'],
        ], [], ['actual' => 'contraseña actual', 'nueva' => 'nueva contraseña']);
        if (! Hash::check($d['actual'], $yo->contrasena)) {
            throw ValidationException::withMessages(['actual' => 'La contraseña actual no es correcta.']);
        }
        $yo->contrasena = $d['nueva'];
        $yo->save();
        DB::table('sessions')->where('user_id', $yo->id)->where('id', '<>', $request->session()->getId())->delete();
        Auditoria::registrar('cambiar_contrasena', 'sistema', 'Cambio de contraseña de la cuenta Root', $yo);

        return back()->with('exito', 'Contraseña actualizada.');
    }

    public function codigos(Request $request, DosFactores $dosFactores)
    {
        $yo = $request->user();
        $codigos = $dosFactores->regenerarCodigosRecuperacion($yo);
        Auditoria::registrar('regenerar_codigos', 'sistema', 'Códigos de recuperación de la cuenta Root regenerados', $yo);

        return back()->with('sistema.codigos_nuevos', $codigos)->with('exito', 'Se generaron códigos nuevos; los anteriores ya no sirven.');
    }
}