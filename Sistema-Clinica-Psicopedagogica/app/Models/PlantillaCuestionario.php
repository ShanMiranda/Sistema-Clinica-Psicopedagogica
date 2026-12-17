<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlantillaCuestionario extends Model
{
    protected $table = 'plantillas_cuestionario';

    protected $guarded = ['id'];

    protected $casts = ['activa' => 'boolean'];

    public function preguntas(): HasMany
    {
        return $this->hasMany(PreguntaCuestionario::class, 'plantilla_id')->orderBy('posicion');
    }

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(CuestionarioInicial::class, 'plantilla_id');
    }

    public static function activa(): ?self
    {
        return static::where('activa', true)->with('preguntas')->latest('version')->first();
    }
}