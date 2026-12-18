<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentoPersonal extends Model
{
    use SoftDeletes;

    protected $table = 'documentos_personal';

    /** Estados de revisión: lo que sube el coordinador queda aprobado; lo que sube el colaborador, en revisión. */
    public const ESTADOS_REVISION = ['en_revision' => 'En revisión', 'aprobado' => 'Aprobado', 'rechazado' => 'Rechazado'];

    public const PREFIJO_MOTIVO_CANCELACION = '[CANCELACION_APROBACION] ';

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

    public function getAprobacionCanceladaAttribute(): bool
    {
        return $this->trashed() && str_starts_with((string) $this->motivo_rechazo, self::PREFIJO_MOTIVO_CANCELACION);
    }

    public function getMotivoCancelacionAttribute(): ?string
    {
        if (! $this->aprobacion_cancelada) {
            return null;
        }

        return substr((string) $this->motivo_rechazo, strlen(self::PREFIJO_MOTIVO_CANCELACION));
    }

    public function getTipoLegibleAttribute(): string
    {
        return config('clinica.documentos_requeridos')[$this->tipo] ?? $this->tipo;
    }
}