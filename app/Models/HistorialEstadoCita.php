<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialEstadoCita extends Model
{
    public $timestamps = false;

    protected $table = 'historial_estados_cita';

    protected $guarded = ['id'];

    protected $casts = ['cambiado_en' => 'datetime'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'cambiado_por');
    }
}