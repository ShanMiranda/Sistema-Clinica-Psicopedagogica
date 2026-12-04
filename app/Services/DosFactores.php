<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Str;

/**
 * Segundo factor de autenticación TOTP (RFC 6238 sobre HOTP, RFC 4226), sin bibliotecas externas.
 *
 *  - HMAC-SHA1, intervalos de 30 segundos y códigos de 6 dígitos (compatibles con Google Authenticator,
 *    Microsoft Authenticator, Aegis, FreeOTP, 2FAS…).
 *  - Se acepta el intervalo actual y uno antes o después (±30 s) para tolerar relojes desfasados.
 *  - Un código ya aceptado no se vuelve a aceptar (se guarda el último intervalo usado).
 *  - 8 códigos de recuperación de un solo uso; solo se guarda su hash SHA-256.
 *  - El secreto se guarda cifrado con la APP_KEY (cast «encrypted» del modelo).
 *
 * No se genera código QR (decisión R7-B): se muestra la clave para capturarla a mano y un enlace otpauth://.
 */
class DosFactores
{
    public const DIGITOS = 6;

    public const PERIODO = 30;

    public const VENTANA = 1;

    public const CODIGOS_RECUPERACION = 8;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secreto aleatorio de 160 bits en Base32 (32 caracteres). */
    public function generarSecreto(): string
    {
        return $this->base32(random_bytes(20));
    }

    /** Código TOTP para un intervalo dado (por omisión, el actual). */
    public function codigo(string $secreto, ?int $paso = null): string
    {
        $paso ??= $this->pasoActual();
        $hash = hash_hmac('sha1', pack('J', $paso), $this->deBase32($secreto), true);
        $desplazamiento = ord($hash[19]) & 0x0F;
        $binario = ((ord($hash[$desplazamiento]) & 0x7F) << 24)
            | (ord($hash[$desplazamiento + 1]) << 16)
            | (ord($hash[$desplazamiento + 2]) << 8)
            | ord($hash[$desplazamiento + 3]);

        return str_pad((string) ($binario % (10 ** self::DIGITOS)), self::DIGITOS, '0', STR_PAD_LEFT);
    }

    public function pasoActual(): int
    {
        return intdiv(now()->getTimestamp(), self::PERIODO);
    }

    /**
     * Devuelve el intervalo en que el código es válido (dentro de la ventana y posterior al último usado)
     * o null. No guarda nada: para iniciar sesión use verificar().
     */
    public function pasoValido(string $secreto, string $codigo, ?int $ultimoPaso = null): ?int
    {
        $codigo = preg_replace('/\s+/', '', $codigo);
        if (! preg_match('/^\d{'.self::DIGITOS.'}$/', $codigo)) {
            return null;
        }
        $actual = $this->pasoActual();
        for ($p = $actual - self::VENTANA; $p <= $actual + self::VENTANA; $p++) {
            if (($ultimoPaso === null || $p > $ultimoPaso) && hash_equals($this->codigo($secreto, $p), $codigo)) {
                return $p;
            }
        }

        return null;
    }

    /** Verifica el código TOTP del usuario y lo marca como usado (protección contra reutilización). */
    public function verificar(Usuario $usuario, string $codigo): bool
    {
        if (! $usuario->tieneDosFactores()) {
            return false;
        }
        $paso = $this->pasoValido($usuario->dos_factores_secreto, $codigo, $usuario->dos_factores_ultimo_paso);
        if ($paso === null) {
            return false;
        }
        $usuario->forceFill(['dos_factores_ultimo_paso' => $paso])->save();

        return true;
    }

    /** Usa (y consume) un código de recuperación. */
    public function usarCodigoRecuperacion(Usuario $usuario, string $codigo): bool
    {
        $hash = $this->hashRecuperacion($codigo);
        $restantes = $usuario->dos_factores_recuperacion ?? [];
        $indice = array_search($hash, $restantes, true);
        if ($indice === false) {
            return false;
        }
        unset($restantes[$indice]);
        $usuario->forceFill(['dos_factores_recuperacion' => array_values($restantes)])->save();

        return true;
    }

    /**
     * Activa el segundo factor después de comprobar un código generado con el secreto propuesto.
     * Devuelve los códigos de recuperación en claro (se muestran UNA sola vez).
     */
    public function activar(Usuario $usuario, string $secreto, string $codigo): ?array
    {
        $paso = $this->pasoValido($secreto, $codigo);
        if ($paso === null) {
            return null;
        }
        $codigos = $this->nuevosCodigosRecuperacion();
        $usuario->forceFill([
            'dos_factores_secreto' => $secreto,
            'dos_factores_activado_en' => now(),
            'dos_factores_ultimo_paso' => $paso,
            'dos_factores_recuperacion' => array_map(fn ($c) => $this->hashRecuperacion($c), $codigos),
        ])->save();

        return $codigos;
    }

    public function desactivar(Usuario $usuario): void
    {
        $usuario->forceFill([
            'dos_factores_secreto' => null, 'dos_factores_activado_en' => null,
            'dos_factores_recuperacion' => null, 'dos_factores_ultimo_paso' => null,
        ])->save();
    }

    /** Genera códigos nuevos (invalida los anteriores) y los devuelve en claro. */
    public function regenerarCodigosRecuperacion(Usuario $usuario): array
    {
        $codigos = $this->nuevosCodigosRecuperacion();
        $usuario->forceFill(['dos_factores_recuperacion' => array_map(fn ($c) => $this->hashRecuperacion($c), $codigos)])->save();

        return $codigos;
    }

    /** Enlace para apps que lo admiten (en el mismo dispositivo) o para copiarlo a un generador de QR propio. */
    public function enlaceOtpauth(string $correo, string $secreto): string
    {
        $emisor = 'Clinica Jean Piaget';

        return 'otpauth://totp/'.rawurlencode($emisor.':'.$correo).'?'.http_build_query([
            'secret' => $secreto, 'issuer' => $emisor, 'algorithm' => 'SHA1', 'digits' => self::DIGITOS, 'period' => self::PERIODO,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** Clave agrupada de 4 en 4 para capturarla a mano sin errores. */
    public function claveLegible(string $secreto): string
    {
        return trim(chunk_split($secreto, 4, ' '));
    }

    // ------------------------------------------------------------------ Internos

    private function nuevosCodigosRecuperacion(): array
    {
        // Sin caracteres ambiguos (0/O, 1/I/L).
        $alfabeto = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

        return array_map(function () use ($alfabeto) {
            $c = '';
            for ($i = 0; $i < 10; $i++) {
                $c .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }

            return substr($c, 0, 5).'-'.substr($c, 5);
        }, range(1, self::CODIGOS_RECUPERACION));
    }

    private function hashRecuperacion(string $codigo): string
    {
        return hash('sha256', Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $codigo)));
    }

    public function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $b) {
            $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }
        $salida = '';
        foreach (str_split($bits, 5) as $grupo) {
            $salida .= self::BASE32[bindec(str_pad($grupo, 5, '0'))];
        }

        return $salida;
    }

    public function deBase32(string $texto): string
    {
        $texto = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $texto));
        $bits = '';
        foreach (str_split($texto) as $c) {
            $bits .= str_pad(decbin(strpos(self::BASE32, $c)), 5, '0', STR_PAD_LEFT);
        }
        $salida = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $salida .= chr(bindec($byte));
            }
        }

        return $salida;
    }
}