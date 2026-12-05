<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\Auditoria;
use App\Services\DosFactores;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'correo' => ['required', 'email'],
            'contrasena' => ['required', 'string'],
        ], [], ['correo' => 'correo electrónico', 'contrasena' => 'contraseña']);

        $llave = Str::lower($datos['correo']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($llave, 5)) {
            throw ValidationException::withMessages(['correo' => 'Demasiados intentos. Intenta de nuevo en '.RateLimiter::availableIn($llave).' segundos.']);
        }

        $usuario = Usuario::where('correo', $datos['correo'])->first();
        if (! $usuario || ! Hash::check($datos['contrasena'], $usuario->contrasena)) {
            RateLimiter::hit($llave, 60);
            // Decisión R9-A: solo se auditan los intentos fallidos contra la cuenta Root.
            if ($usuario?->esRoot()) {
                Auditoria::registrar('login_fallido', 'acceso', 'Intento de inicio de sesión fallido (contraseña) en la cuenta Root', $usuario, null, null, null, null, $usuario, 'fallo');
            }
            throw ValidationException::withMessages(['correo' => 'El correo o la contraseña no son correctos.']);
        }
        RateLimiter::clear($llave);

        // Solo cuentas activas inician sesión (bandera is_active del MVP).
        $mensaje = match ($usuario->estado) {
            'pendiente' => 'Tu solicitud de registro está en revisión. Te avisaremos cuando la coordinación la apruebe.',
            'rechazada' => 'Tu solicitud de registro no fue aprobada'.($usuario->motivo_estado ? ": {$usuario->motivo_estado}" : '.').' Puedes corregir tus datos y volver a solicitar desde «Registrarme».',
            'suspendida' => $usuario->esRoot() ? 'La cuenta técnica está bloqueada. Debe desbloquearse desde la consola del servidor.' : 'Tu cuenta está suspendida. Comunícate con la coordinación de la clínica.',
            default => null,
        };
        if ($mensaje) {
            return back()->withInput($request->only('correo'))->with('error', $mensaje);
        }

        // Segundo factor: obligatorio para Root y opcional para quien lo active (decisión R8-A).
        if ($usuario->esRoot() || $usuario->tieneDosFactores()) {
            if (! $usuario->tieneDosFactores()) {
                return back()->with('error', 'La cuenta técnica no tiene configurado el segundo factor. Configúralo desde la consola del servidor (clinica:root-recuperar).');
            }
            $request->session()->put('login.dos_factores', ['usuario' => $usuario->id, 'expira' => now()->addMinutes(5)->getTimestamp()]);

            return redirect()->route('login.verificacion');
        }

        return $this->completar($request, $usuario);
    }

    /** Pantalla para escribir el código de la app autenticadora (o un código de recuperación). */
    public function verificacion(Request $request)
    {
        if (! $this->pendiente($request)) {
            return redirect()->route('login')->with('error', 'Vuelve a escribir tu correo y contraseña.');
        }

        return view('auth.verificacion');
    }

    public function verificar(Request $request, DosFactores $dosFactores)
    {
        $usuario = $this->pendiente($request);
        if (! $usuario) {
            return redirect()->route('login')->with('error', 'La verificación expiró. Vuelve a escribir tu correo y contraseña.');
        }
        $codigo = $request->validate(['codigo' => ['required', 'string', 'max:20']], [], ['codigo' => 'código'])['codigo'];

        $llave = 'dos-factores|'.$usuario->id;
        if (RateLimiter::tooManyAttempts($llave, 5)) {
            $request->session()->forget('login.dos_factores');

            return redirect()->route('login')->with('error', 'Demasiados códigos incorrectos. Espera '.RateLimiter::availableIn($llave).' segundos y vuelve a iniciar sesión.');
        }

        $esRecuperacion = ! preg_match('/^\s*\d{6}\s*$/', $codigo);
        $valido = $esRecuperacion ? $dosFactores->usarCodigoRecuperacion($usuario, $codigo) : $dosFactores->verificar($usuario, $codigo);
        if (! $valido) {
            RateLimiter::hit($llave, 300);
            if ($usuario->esRoot()) {
                Auditoria::registrar('login_fallido', 'acceso', 'Código de segundo factor incorrecto en la cuenta Root', $usuario, null, null, null, null, $usuario, 'fallo');
            }
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto o ya se utilizó.']);
        }
        RateLimiter::clear($llave);
        $request->session()->forget('login.dos_factores');
        if ($esRecuperacion) {
            Auditoria::registrar('usar_codigo_recuperacion', 'acceso', 'Inicio de sesión con un código de recuperación (quedan '.count($usuario->dos_factores_recuperacion ?? []).')', $usuario, null, null, null, null, $usuario);
        }

        return $this->completar($request, $usuario->fresh(), dosFactores: true);
    }

    /** Cuenta que ya dio una contraseña correcta y está esperando el segundo factor. */
    private function pendiente(Request $request): ?Usuario
    {
        $p = $request->session()->get('login.dos_factores');
        if (! $p || $p['expira'] < now()->getTimestamp()) {
            return null;
        }
        $usuario = Usuario::find($p['usuario']);

        return $usuario?->estado === 'activa' ? $usuario : null;
    }

    private function completar(Request $request, Usuario $usuario, bool $dosFactores = false)
    {
        Auth::login($usuario);
        $request->session()->regenerate();
        $usuario->forceFill(['ultimo_acceso_en' => now()])->save();
        $request->session()->put('rol_activo', $usuario->roles()->orderBy('prioridad')->value('clave'));
        if ($dosFactores) {
            $request->session()->put('dos_factores_verificado_en', now()->getTimestamp());
        }
        Auditoria::registrar('login', 'acceso', 'Inicio de sesión'.($dosFactores ? ' (con segundo factor)' : ''), $usuario);

        // Toda sesión inicia en su panel (no se reanuda la última URL solicitada antes de autenticarse).
        $request->session()->forget('url.intended');

        if ($usuario->esRoot()) {
            // Sesión única para Root: se cierran las demás sesiones abiertas de la cuenta.
            DB::table('sessions')->where('user_id', $usuario->id)->where('id', '<>', $request->session()->getId())->delete();
            $request->session()->put('sistema.ultima_actividad', now()->getTimestamp());

            return redirect()->route('sistema.panel');
        }

        return redirect()->route('panel');
    }

    public function destroy(Request $request)
    {
        Auditoria::registrar('logout', 'acceso', 'Cierre de sesión', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('exito', 'Sesión cerrada correctamente.');
    }
}