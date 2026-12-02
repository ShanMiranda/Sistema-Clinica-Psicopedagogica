<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParticipanteCita extends Model
{
    protected $table = 'participantes_cita';

    protected $guarded = ['id', 'rango_tiempo', 'activo'];

    protected $casts = ['activo' => 'boolean'];

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'cita_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}