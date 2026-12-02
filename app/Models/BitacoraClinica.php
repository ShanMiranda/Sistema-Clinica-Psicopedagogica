<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bitácora clínica de una intervención (fusión de Registros_Historial + Reporte_Bitácora).
 */
class BitacoraClinica extends Model
{
    public const CAMPOS_CLINICOS = ['objetivo', 'descripcion_actividad', 'observaciones', 'hora_inicio', 'hora_termino'];

    protected $table = 'bitacoras_clinicas';

    protected $guarded = ['id'];

    protected $casts = ['registrada_en' => 'datetime'];

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'cita_id');
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'autor_id');
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(VersionBitacora::class, 'bitacora_clinica_id')->orderByDesc('version');
    }

    public function evidencias(): HasMany
    {
        return $this->hasMany(EvidenciaBitacora::class, 'bitacora_clinica_id');
    }

    /** Bandera has_evidence del MVP (calculada, no almacenada). */
    public function getTieneEvidenciaAttribute(): bool
    {
        return $this->relationLoaded('evidencias') ? $this->evidencias->isNotEmpty() : $this->evidencias()->exists();
    }

    public function estaRegistrada(): bool
    {
        return $this->estado === 'registrada';
    }

    /** ¿El autor aún puede corregir sin autorización del coordinador? */
    public function dentroDePlazoCorreccion(): bool
    {
        $horas = (int) Configuracion::valor('horas_correccion_bitacora', 48);

        return $this->registrada_en === null || $this->registrada_en->diffInHours(now()) < $horas;
    }
}