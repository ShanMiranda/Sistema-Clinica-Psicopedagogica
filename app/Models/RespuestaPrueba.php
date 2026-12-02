<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RespuestaPrueba extends Model
{
    protected $table = 'respuestas_prueba';

    protected $guarded = ['id'];

    protected $casts = ['respuesta' => 'json'];
}