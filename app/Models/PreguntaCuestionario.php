<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PreguntaCuestionario extends Model
{
    protected $table = 'preguntas_cuestionario';

    protected $guarded = ['id'];

    protected $casts = ['opciones' => 'array', 'obligatoria' => 'boolean'];
}