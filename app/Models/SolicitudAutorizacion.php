<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudAutorizacion extends Model
{
    public const ESTADOS = [
        'pendiente' => 'Pendiente', 'aprobada' => 'Aprobada (por aplicar)', 'rechazada' => 'Rechazada',
        'usada' => 'Aplicada', 'expirada' => 'Expirada', 'cancelada' => 'Cancelada',
    ];

    protected $table = 'solicitudes_autorizacion';

    protected $guarded = ['id'];

    protected $casts = [
        'carga' => 'array', 'valores_actuales' => 'array', 'decidida_en' => 'datetime', 'expira_en' => 'datetime', 'usada_en' => 'datetime',
    ];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'solicitada_por');
    }

    public function decisor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'decidida_por');
    }

    public function estaVigente(): bool
    {
        return $this->expira_en->isFuture();
    }
}