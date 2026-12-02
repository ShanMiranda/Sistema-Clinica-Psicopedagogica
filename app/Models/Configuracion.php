<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Configuracion extends Model
{
    public const UPDATED_AT = 'updated_at';

    public const CREATED_AT = null;

    protected $table = 'configuraciones';

    protected $primaryKey = 'clave';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['valor' => 'json'];

    /** @var array<string, mixed> Caché por petición (se limpia al guardar un ajuste). */
    private static array $cache = [];

    protected static function booted(): void
    {
        static::saved(fn () => static::$cache = []);
    }

    /** Lee un ajuste con caché por petición. Si no existe, usa el valor inicial de config/clinica.php. */
    public static function valor(string $clave, mixed $porDefecto = null): mixed
    {
        if (! array_key_exists($clave, static::$cache)) {
            static::$cache[$clave] = static::find($clave)?->valor;
        }

        return static::$cache[$clave] ?? $porDefecto
            ?? (config("clinica.configuraciones.$clave")[0] ?? config("clinica.configuraciones_sistema.$clave")[0] ?? null);
    }

    public static function limpiarCache(): void
    {
        static::$cache = [];
    }
}
