<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Cita extends Model
{
    public const ESTADOS = [
        'programada' => 'Programada',
        'en_curso' => 'En curso',
        'completada' => 'Completada',
        'inasistencia' => 'Inasistencia',
        'cancelada' => 'Cancelada',
        'reagendada' => 'Reagendada',
    ];

    /**
     * Situación que se MUESTRA (calculada con el estado guardado y la hora actual; no se almacena).
     * «en_curso» en la base significa «asistió, bitácora pendiente».
     */
    public const SITUACIONES = [
        'programada' => 'Programada',
        'en_horario' => 'En horario · sin asistencia',
        'sin_asistencia' => 'Asistencia sin registrar',
        'en_sesion' => 'En sesión',
        'bitacora_pendiente' => 'Atendida · bitácora pendiente',
        'atendida' => 'Atendida',
        'inasistencia' => 'No asistió',
        'cancelada' => 'Cancelada',
        'reagendada' => 'Reagendada',
    ];

    /** Minutos después del inicio a partir de los cuales se puede registrar «No asistió». */
    public const TOLERANCIA_INASISTENCIA_MINUTOS = 15;

    /** Estados en los que la cita ocupa la agenda. */
    public const ESTADOS_ACTIVOS = ['programada', 'en_curso', 'completada', 'inasistencia'];

    protected $table = 'citas';

    protected $guarded = ['id', 'duracion_minutos'];

    protected $casts = [
        'inicia_en' => 'datetime',
        'termina_en' => 'datetime',
        'requiere_coterapeuta' => 'boolean',
        'cancelada_en' => 'datetime',
        'completada_en' => 'datetime',
    ];

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'paciente_id')->withTrashed();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaClinica::class, 'area_clinica_id');
    }

    public function participantes(): HasMany
    {
        return $this->hasMany(ParticipanteCita::class, 'cita_id');
    }

    public function responsable(): HasOne
    {
        return $this->hasOne(ParticipanteCita::class, 'cita_id')->where('papel', 'responsable');
    }

    public function coterapeuta(): HasOne
    {
        return $this->hasOne(ParticipanteCita::class, 'cita_id')->where('papel', 'co_terapeuta');
    }

    public function asistencia(): HasOne
    {
        return $this->hasOne(AsistenciaCita::class, 'cita_id');
    }

    public function bitacora(): HasOne
    {
        return $this->hasOne(BitacoraClinica::class, 'cita_id');
    }

    public function observaciones(): HasMany
    {
        return $this->hasMany(ObservacionSesion::class, 'cita_id')->latest();
    }

    public function historialEstados(): HasMany
    {
        return $this->hasMany(HistorialEstadoCita::class, 'cita_id')->orderBy('cambiado_en');
    }

    public function agendador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'agendada_por');
    }

    public function citaOriginal(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'reagendada_de_id');
    }

    public function citaReagendada(): HasOne
    {
        return $this->hasOne(Cita::class, 'reagendada_de_id');
    }

    // ---------------------------------------------------------------- Reglas

    public function idResponsable(): ?int
    {
        return $this->participantes->firstWhere('papel', 'responsable')?->usuario_id;
    }

    public function idCoterapeuta(): ?int
    {
        return $this->participantes->firstWhere('papel', 'co_terapeuta')?->usuario_id;
    }

    public function participa(Usuario $u): bool
    {
        return $this->participantes->contains('usuario_id', $u->id);
    }

    /** RN08: una cita completada o cuyo horario ya pasó tiene fecha, hora y especialistas protegidos. */
    public function estaProtegida(): bool
    {
        return $this->estado === 'completada' || $this->inicia_en->isPast();
    }

    public function situacion(): string
    {
        return match ($this->estado) {
            'programada' => $this->inicia_en->isFuture() ? 'programada' : ($this->termina_en->isFuture() ? 'en_horario' : 'sin_asistencia'),
            'en_curso' => $this->termina_en->isFuture() ? 'en_sesion' : 'bitacora_pendiente',
            'completada' => 'atendida',
            default => $this->estado,
        };
    }

    public function etiquetaSituacion(): string
    {
        return self::SITUACIONES[$this->situacion()];
    }

    /** «Asistió» se registra desde la hora de inicio (sin límite posterior). */
    public function admiteRegistrarAsistio(): bool
    {
        return in_array($this->estado, ['programada', 'inasistencia'], true) && ! $this->inicia_en->isFuture();
    }

    /** «No asistió» se registra a partir de la tolerancia (inicio + 15 min), sin límite posterior. */
    public function admiteRegistrarInasistencia(): bool
    {
        return in_array($this->estado, ['programada', 'en_curso'], true)
            && ! $this->inicia_en->copy()->addMinutes(self::TOLERANCIA_INASISTENCIA_MINUTOS)->isFuture();
    }

    /** Citas cuyo horario ya terminó sin que se registrara la asistencia. */
    public function scopeAsistenciaSinRegistrar(Builder $q): Builder
    {
        return $q->where('estado', 'programada')->where('termina_en', '<=', now());
    }

    public function admiteCambiosOperativos(): bool
    {
        return in_array($this->estado, ['programada'], true);
    }

    public function scopeActivas(Builder $q): Builder
    {
        return $q->whereIn('estado', self::ESTADOS_ACTIVOS);
    }

    public function scopeEnRango(Builder $q, $desde, $hasta): Builder
    {
        return $q->where('inicia_en', '<', $hasta)->where('termina_en', '>', $desde);
    }

    public function scopeDeUsuario(Builder $q, int $usuarioId): Builder
    {
        return $q->whereHas('participantes', fn ($p) => $p->where('usuario_id', $usuarioId));
    }
}