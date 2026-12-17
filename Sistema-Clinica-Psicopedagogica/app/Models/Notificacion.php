<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Notificacion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'notificaciones';

    protected $guarded = ['id'];

    protected $casts = ['leida_en' => 'datetime'];

    public function scopeNoLeidas(Builder $q): Builder
    {
        return $q->whereNull('leida_en');
    }
}