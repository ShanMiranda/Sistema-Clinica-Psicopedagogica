<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Evaluacion extends Model
{
    public const ESTADOS = ['pendiente' => 'Pendiente', 'en_proceso' => 'En proceso', 'finalizada' => 'Finalizada'];

    protected $table = 'evaluaciones';

    protected $guarded = ['id'];

    protected $casts = ['iniciada_en' => 'datetime', 'finalizada_en' => 'datetime'];

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function prueba(): BelongsTo
    {
        return $this->belongsTo(Prueba::class, 'prueba_id');
    }

    public function aplicador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'aplicada_por');
    }

    public function respuestas(): HasMany
    {
        return $this->hasMany(RespuestaPrueba::class, 'evaluacion_id');
    }

    public function resultados(): HasMany
    {
        return $this->hasMany(ResultadoPrueba::class, 'evaluacion_id');
    }
}