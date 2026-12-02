<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Rol extends Model
{
    protected $table = 'roles';

    protected $guarded = ['id'];

    protected $casts = ['es_clinico' => 'boolean', 'es_sistema' => 'boolean'];

    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'rol_permiso', 'rol_id', 'permiso_id');
    }

    public function usuarios(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'rol_usuario', 'rol_id', 'usuario_id');
    }

    /** Roles de la clínica: excluye el rol técnico Root de todos los formularios y listados. */
    public function scopeDeLaClinica(Builder $q): Builder
    {
        return $q->whereNotIn('clave', config('clinica.roles_tecnicos'));
    }

    public function esReservadoRoot(): bool
    {
        return in_array($this->clave, config('clinica.roles_reservados_root'), true);
    }

    /** Ids de roles que el actor puede asignar desde la clínica (nunca Root; Coordinador solo desde la consola Root). */
    public static function idsAsignablesPor(Usuario $actor): array
    {
        return static::deLaClinica()
            ->when(! $actor->esRoot(), fn ($q) => $q->whereNotIn('clave', config('clinica.roles_reservados_root')))
            ->pluck('id')->all();
    }
}