<?php

namespace App\Services;

use App\Models\AuditoriaMovimiento;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Bitácora de auditoría (solo inserción). Registra quién, con qué rol, qué hizo,
 * sobre qué registro, cuándo y los valores anteriores/posteriores.
 */
class Auditoria
{
    /** Nunca se guardan en auditoría. */
    private const CAMPOS_SENSIBLES = ['contrasena', 'contrasena_seguridad', 'remember_token', 'password'];

    public static function registrar(
        string $accion,
        string $modulo,
        string $descripcion,
        ?Model $registro = null,
        ?array $antes = null,
        ?array $despues = null,
        ?string $justificacion = null,
        ?int $autorizacionId = null,
        ?Usuario $actor = null,
        string $resultado = 'exito',
    ): AuditoriaMovimiento {
        $actor ??= auth()->user();
        $request = request();

        return AuditoriaMovimiento::create([
            'usuario_id' => $actor?->id,
            'rol_id' => $actor?->rolActivo()?->id,
            'accion' => $accion,
            'resultado' => $resultado,
            'modulo' => $modulo,
            'auditable_tipo' => $registro ? class_basename($registro) : null,
            // auditable_id es numérico: los modelos con llave de texto (p. ej. Configuracion, cuya llave es «clave»)
            // se registran sin id; la llave queda en la descripción y en los valores.
            'auditable_id' => is_int($registro?->getKey()) || ctype_digit((string) $registro?->getKey()) ? $registro?->getKey() : null,
            'descripcion' => $descripcion,
            'valores_anteriores' => self::limpiar($antes),
            'valores_nuevos' => self::limpiar($despues),
            'justificacion' => $justificacion,
            'solicitud_autorizacion_id' => $autorizacionId,
            'ip' => $request?->ip(),
            'agente_usuario' => mb_substr((string) $request?->userAgent(), 0, 255) ?: null,
        ]);
    }

    /** Devuelve [antes, después] solo con los campos modificados de un modelo aún no guardado. */
    public static function diferencias(Model $modelo): array
    {
        $sucios = $modelo->getDirty();
        $antes = [];
        foreach (array_keys($sucios) as $campo) {
            $antes[$campo] = $modelo->getOriginal($campo);
        }

        return [self::normalizar($antes), self::normalizar($sucios)];
    }

    private static function normalizar(array $valores): array
    {
        return array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v, $valores);
    }

    private static function limpiar(?array $valores): ?array
    {
        if ($valores === null) {
            return null;
        }
        foreach (self::CAMPOS_SENSIBLES as $campo) {
            if (array_key_exists($campo, $valores)) {
                $valores[$campo] = '[protegido]';
            }
        }

        return self::normalizar($valores);
    }
}