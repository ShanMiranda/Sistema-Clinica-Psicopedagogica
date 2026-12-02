<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CuestionarioInicial extends Model
{
    protected $table = 'cuestionarios_iniciales';

    protected $guarded = ['id'];

    protected $casts = ['aplicado_en' => 'date', 'completado_en' => 'datetime'];

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(PlantillaCuestionario::class, 'plantilla_id');
    }

    public function respuestas(): HasMany
    {
        return $this->hasMany(RespuestaCuestionario::class, 'cuestionario_inicial_id');
    }

    public function registrador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }
}
