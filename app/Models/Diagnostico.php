<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Diagnostico extends Model
{
    protected $table = 'diagnosticos';

    protected $guarded = ['id'];

    protected $casts = ['fecha_diagnostico' => 'date'];

    public function especialista(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function evaluaciones(): BelongsToMany
    {
        return $this->belongsToMany(Evaluacion::class, 'diagnostico_evaluacion', 'diagnostico_id', 'evaluacion_id');
    }
}