<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AreaClinica extends Model
{
    protected $table = 'areas_clinicas';

    protected $guarded = ['id'];

    protected $casts = ['activa' => 'boolean'];

    public function scopeActivas(Builder $q): Builder
    {
        return $q->where('activa', true)->orderBy('nombre');
    }
}