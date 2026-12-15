<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ResultadoPrueba extends Model
{
    protected $table = 'resultados_pruebas';

    protected $guarded = ['id'];

    protected $casts = ['detalles' => 'array', 'puntaje' => 'decimal:2'];
}
