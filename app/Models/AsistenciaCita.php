<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsistenciaCita extends Model
{
    protected $table = 'asistencias_cita';

    protected $guarded = ['id'];

    protected $casts = ['asistio' => 'boolean', 'registrada_en' => 'datetime'];

    public function registrador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrada_por');
    }
}