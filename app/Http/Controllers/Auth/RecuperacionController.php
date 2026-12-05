<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as ReglaContrasena;
use Illuminate\Validation\ValidationException;

/**
 * Recuperación de la contraseña de ACCESO por correo (decisión 17-A, H-14).
 *
 *  - Solo cuentas activas y que no sean Root; la contraseña de seguridad del coordinador no se recupera así.
 *  - La respuesta es la misma exista o no la cuenta (no revela qué correos están registrados).
 *  - El enlace vence a los 60 minutos y es de un solo uso (mecanismo estándar de Laravel).
 *  - Al restablecer se cierran las demás sesiones abiertas de la cuenta.
 */
class RecuperacionController extends Controller
{
    private const MENSAJE_GENERICO = 'Si el correo corresponde a una cuenta activa, recibirás un enlace para restablecer tu contraseña. Revisa también la carpeta de correo no deseado.';

    public function create()
    {
        return view('auth.recuperar');
    }

    public function enviar(Request $request)
    {
        $correo = $request->validate(['correo' => ['required', 'email']], [], ['correo' => 'correo electrónico'])['correo'];

        Password::broker()->sendResetLink(['correo' => $correo], function (Usuario $usuario, string $token) {
            if ($usuario->estado === 'activa' && ! $usuario->esRoot()) {
                $usuario->sendPasswordResetNotification($token);
                Auditoria::registrar('solicitar_restablecimiento', 'acceso', 'Envío de enlace para restablecer la contraseña', $usuario, null, null, null, null, $usuario);
            }
        });

        return back()->with('exito', self::MENSAJE_GENERICO);
    }

    public function editar(Request $request, string $token)
    {
        return view('auth.restablecer', ['token' => $token, 'correo' => $request->query('correo')]);
    }

    public function restablecer(Request $request)
    {
        $datos = $request->validate([
            'token' => ['required', 'string'],
            'correo' => ['required', 'email'],
            'contrasena' => ['required', 'confirmed', ReglaContrasena::min(10)->letters()->numbers()],
        ], [], ['correo' => 'correo electrónico', 'contrasena' => 'nueva contraseña']);

        $estado = Password::broker()->reset(
            ['correo' => $datos['correo'], 'token' => $datos['token'], 'password' => $datos['contrasena']],
            function (Usuario $usuario, string $nueva) {
                if ($usuario->estado !== 'activa' || $usuario->esRoot()) {
                    throw ValidationException::withMessages(['correo' => 'El enlace no es válido o ya venció. Solicita uno nuevo.']);
                }
                $usuario->contrasena = $nueva;
                $usuario->debe_cambiar_contrasena = false;
                $usuario->setRememberToken(Str::random(60));
                $usuario->save();
                DB::table('sessions')->where('user_id', $usuario->id)->delete();
                Auditoria::registrar('restablecer_por_correo', 'acceso', 'Contraseña restablecida con el enlace enviado por correo', $usuario, null, null, null, null, $usuario);
            },
        );

        if ($estado !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['correo' => 'El enlace no es válido o ya venció. Solicita uno nuevo.']);
        }

        return redirect()->route('login')->with('exito', 'Tu contraseña se restableció. Ya puedes iniciar sesión.');
    }
}