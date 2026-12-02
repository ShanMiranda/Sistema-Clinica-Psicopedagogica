<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsignacionPaciente extends Model
{
    protected $table = 'terapeuta_paciente';

    protected $guarded = ['id'];

    protected $casts = ['asignado_en' => 'datetime', 'finalizado_en' => 'datetime'];

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}