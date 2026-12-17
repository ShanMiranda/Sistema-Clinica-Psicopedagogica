<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentoPersonal extends Model
{
    use SoftDeletes;

    protected $table = 'documentos_personal';

    /** Estados de revisión: las cargas de coordinación quedan aprobadas; las del resto del personal, en revisión. */
    public const ESTADOS_REVISION = ['en_revision' => 'En revisión', 'aprobado' => 'Aprobado', 'rechazado' => 'Rechazado'];

    protected $guarded = ['id'];

    protected $casts = ['revisado_en' => 'datetime'];

    public function revisor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'revisado_por');
    }

    public function perfil(): BelongsTo
    {
        return $this->belongsTo(PerfilPersonal::class, 'perfil_personal_id');
    }

    public function getTipoLegibleAttribute(): string
    {
        return config('clinica.documentos_requeridos')[$this->tipo] ?? $this->tipo;
    }
}