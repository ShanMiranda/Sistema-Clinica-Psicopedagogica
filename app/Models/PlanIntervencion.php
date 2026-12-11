<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Plan de intervención de un paciente (PDF). Solo una versión está vigente a la vez. */
class PlanIntervencion extends Model
{
    protected $table = 'planes_intervencion';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['vigente' => 'boolean', 'reemplazado_en' => 'datetime'];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'subido_por');
    }
}

