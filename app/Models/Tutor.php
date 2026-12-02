<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Tutor extends Model
{
    use SoftDeletes;

    protected $table = 'tutores';

    protected $guarded = ['id'];

    public function pacientes(): BelongsToMany
    {
        return $this->belongsToMany(Paciente::class, 'paciente_tutor', 'tutor_id', 'paciente_id')
            ->withPivot(['id', 'parentesco', 'es_principal', 'es_contacto_emergencia'])->withTimestamps();
    }

    /** Tutores vinculados a algún paciente que el usuario puede consultar (no expone tutores de otros expedientes). */
    public function scopeVisiblesPara(Builder $q, Usuario $u): Builder
    {
        return $q->whereHas('pacientes', fn ($p) => $p->visiblesPara($u));
    }

    public static function soloDigitos(?string $telefono): string
    {
        return preg_replace('/\D+/', '', (string) $telefono);
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombre} {$this->apellido_paterno} {$this->apellido_materno}");
    }
}