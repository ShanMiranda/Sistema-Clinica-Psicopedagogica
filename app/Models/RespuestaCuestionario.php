<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RespuestaCuestionario extends Model
{
    protected $table = 'respuestas_cuestionario';

    protected $guarded = ['id'];

    protected $casts = ['respuesta' => 'json'];
}