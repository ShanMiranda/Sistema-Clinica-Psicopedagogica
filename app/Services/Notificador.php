<?php

namespace App\Services;

use App\Models\Notificacion;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Crea notificaciones a partir de eventos reales del sistema.
 */
class Notificador
{
    /**
     * @param  Usuario|iterable<Usuario>|int|iterable<int>  $destinatarios
     */
    public static function enviar($destinatarios, string $tipo, string $titulo, string $mensaje, ?string $enlace = null, ?Model $relacionado = null, bool $excluirActor = true): void
    {
        $ids = collect(is_iterable($destinatarios) ? $destinatarios : [$destinatarios])
            ->map(fn ($d) => $d instanceof Usuario ? $d->id : (int) $d)
            ->filter()
            ->unique();

        if ($excluirActor && auth()->id()) {
            $ids = $ids->reject(fn ($id) => $id === auth()->id());
        }

        $ahora = now();
        $filas = $ids->map(fn ($id) => [
            'usuario_id' => $id,
            'tipo' => $tipo,
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            'enlace' => $enlace,
            'relacionado_tipo' => $relacionado ? class_basename($relacionado) : null,
            'relacionado_id' => $relacionado?->getKey(),
            'created_at' => $ahora,
        ])->values()->all();

        if ($filas) {
            Notificacion::insert($filas);
        }
    }

    /** Usuarios activos que tienen un permiso concreto (p. ej., todos los que aprueban autorizaciones). */
    public static function conPermiso(string $permiso)
    {
        return Usuario::activos()
            ->whereHas('roles.permisos', fn ($q) => $q->where('clave', $permiso))
            ->pluck('id');
    }

    public static function aCoordinadores(string $tipo, string $titulo, string $mensaje, ?string $enlace = null, ?Model $relacionado = null): void
    {
        self::enviar(Usuario::activos()->conRol('coordinador')->pluck('id'), $tipo, $titulo, $mensaje, $enlace, $relacionado);
    }

    public static function aAdministrativos(string $tipo, string $titulo, string $mensaje, ?string $enlace = null, ?Model $relacionado = null): void
    {
        self::enviar(Usuario::activos()->conRol('administrativo')->pluck('id'), $tipo, $titulo, $mensaje, $enlace, $relacionado);
    }
}