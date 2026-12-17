<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SolicitudRegistro extends Model
{
    protected $table = 'solicitudes_registro';

    protected $guarded = ['id'];

    protected $casts = ['enviada_en' => 'datetime', 'revisada_en' => 'datetime'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function rolSolicitado(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_solicitado_id');
    }

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revisada_por');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoPersonal::class, 'solicitud_registro_id');
    }
}