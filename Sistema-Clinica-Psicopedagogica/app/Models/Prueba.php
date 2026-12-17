<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prueba extends Model
{
    protected $table = 'catalogo_pruebas';

    protected $guarded = ['id'];

    protected $casts = ['activa' => 'boolean'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaClinica::class, 'area_clinica_id');
    }

    public function secciones(): HasMany
    {
        return $this->hasMany(SeccionPrueba::class, 'prueba_id')->orderBy('posicion');
    }

    public function preguntas(): HasMany
    {
        return $this->hasMany(PreguntaPrueba::class, 'prueba_id')->orderBy('posicion');
    }

    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class, 'prueba_id');
    }

    /**Pruebas activas, en preparación (nunca aplicadas) o suspendidas */
    public function etiquetaEstado(): string
    {
        if ($this->activa) {
            return 'Activa';
        }

        return ($this->evaluaciones_count ?? $this->evaluaciones()->count()) > 0 ? 'Suspendida' : 'En preparación';
    }

    /** Solo se elimina lo que nunca se aplicó y no está activo; lo aplicado se suspende para conservar resultados. */
    public function puedeEliminarse(): bool
    {
        return ! $this->activa && $this->evaluaciones()->doesntExist();
    }
}