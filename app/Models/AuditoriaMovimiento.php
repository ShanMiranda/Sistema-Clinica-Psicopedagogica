<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditoriaMovimiento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'auditoria_movimientos';

    protected $guarded = ['id'];

    protected $casts = ['valores_anteriores' => 'array', 'valores_nuevos' => 'array'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }
}