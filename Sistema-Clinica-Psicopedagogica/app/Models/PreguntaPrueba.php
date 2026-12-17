<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PreguntaPrueba extends Model
{
    protected $table = 'preguntas_prueba';

    protected $guarded = ['id'];

    protected $casts = ['opciones' => 'array', 'criterios_calificacion' => 'array', 'obligatoria' => 'boolean'];
}