<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Asignar o retirar el rol de Coordinador exige la contraseña de seguridad de quien lo hace. 
 * Una sesión olvidada abierta no debe bastar.
 */
final class ConfirmacionCoordinador
{
    public const CLAVE_ROL = 'coordinador';

    private const INTENTOS_MAXIMOS = 5;

    
    public static function cambiaCoordinador(array $claveAntes, array $claveDespues): bool
    {
        return in_array(self::CLAVE_ROL, $claveAntes, true) !== in_array(self::CLAVE_ROL, $claveDespues, true);
    }

    /** Verifica la contraseña de seguridad del actor; lanza validación si no coincide o hay demasiados intentos. */
    public static function exigir(Usuario $actor, ?string $contrasena): void
    {
        $llave = 'rol-coordinador:'.$actor->id;
        if (RateLimiter::tooManyAttempts($llave, self::INTENTOS_MAXIMOS)) {
            $seg = RateLimiter::availableIn($llave);
            throw ValidationException::withMessages(['contrasena_seguridad' => "Demasiados intentos fallidos. Espera {$seg} segundos."]);
        }

        $valida = $contrasena !== null && $contrasena !== ''
            && $actor->contrasena_seguridad
            && Hash::check($contrasena, $actor->contrasena_seguridad);

        if (! $valida) {
            RateLimiter::hit($llave, 600);
            Auditoria::registrar('confirmacion_fallida', 'personal', 'Contraseña de seguridad incorrecta al asignar o retirar el rol de Coordinador', null, null, null, null, null, $actor, 'fallo');
            throw ValidationException::withMessages(['contrasena_seguridad' => 'Escribe tu contraseña de seguridad para asignar o retirar el rol de Coordinador.']);
        }

        RateLimiter::clear($llave);
    }
}
