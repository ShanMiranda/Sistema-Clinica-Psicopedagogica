<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Paciente extends Model
{
    use SoftDeletes;

    public const ESTADOS = ['activo' => 'Activo', 'suspendido' => 'Suspendido', 'baja' => 'Baja'];


    public const SEXOS = ['femenino' => 'Femenino', 'masculino' => 'Masculino'];

    public const NIVELES = ['Preescolar', 'Primaria', 'Secundaria', 'Bachillerato', 'Licenciatura', 'Otro'];

    /** Campos de identidad: su modificación posterior al registro es una operación crítica. */
    public const CAMPOS_IDENTIDAD = ['nombre', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento', 'curp'];

    protected $table = 'pacientes';

    protected $guarded = ['id', 'folio', 'registrado_por'];

    protected $casts = ['fecha_nacimiento' => 'date', 'cuestionario_completado' => 'boolean'];

    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaClinica::class, 'area_clinica_id');
    }

    public function registrador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }

    public function tutores(): BelongsToMany
    {
        return $this->belongsToMany(Tutor::class, 'paciente_tutor', 'paciente_id', 'tutor_id')
            ->withPivot(['id', 'parentesco', 'es_principal', 'es_contacto_emergencia'])
            ->withTimestamps()
            ->orderByPivot('es_principal', 'desc');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionPaciente::class, 'paciente_id');
    }

    public function especialistasAsignados(): BelongsToMany
    {
        return $this->belongsToMany(Usuario::class, 'terapeuta_paciente', 'paciente_id', 'usuario_id')
            ->wherePivot('estado', 'activa');
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'paciente_id');
    }

    public function bitacoras(): HasMany
    {
        return $this->hasMany(BitacoraClinica::class, 'paciente_id');
    }

    public function cuestionarios(): HasMany
    {
        return $this->hasMany(CuestionarioInicial::class, 'paciente_id');
    }

    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class, 'paciente_id');
    }

    /**Planes de intervención en PDF */
    public function planesIntervencion(): HasMany
    {
        return $this->hasMany(PlanIntervencion::class)->latest('version');
    }

    public function planVigente(): HasOne
    {
        return $this->hasOne(PlanIntervencion::class)->where('vigente', true);
    }

    public function diagnosticos(): HasMany
    {
        return $this->hasMany(Diagnostico::class, 'paciente_id');
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombre} {$this->apellido_paterno} {$this->apellido_materno}");
    }

    public function getEdadAttribute(): int
    {
        return $this->fecha_nacimiento->age;
    }

    public function getEdadLegibleAttribute(): string
    {
        $d = $this->fecha_nacimiento->diff(now());

        return $d->y > 0 ? "{$d->y} años".($d->y < 6 && $d->m ? ", {$d->m} meses" : '') : "{$d->m} meses";
    }

    public function esMenor(): bool
    {
        return $this->edad < 18;
    }

    public function tutorPrincipal(): ?Tutor
    {
        return $this->tutores->firstWhere('pivot.es_principal', true) ?? $this->tutores->first();
    }
    
    public function scopeVisiblesPara(Builder $q, Usuario $u): Builder
    {
        if ($u->tienePermiso('pacientes.ver_todos')) {
            return $q;
        }

        return $q->where(function (Builder $w) use ($u) {
            $w->whereRaw('false');
            if ($u->tieneAlgunPermiso('pacientes.ver_asignados', 'expediente_clinico.ver_asignados')) {
                $w->orWhereHas('asignaciones', fn ($a) => $a->where('usuario_id', $u->id)->where('estado', 'activa'));
            }
            if ($u->tienePermiso('expediente_clinico.ver_participacion')) {
                $w->orWhereHas('citas.participantes', fn ($p) => $p->where('usuario_id', $u->id));
            }
        });
    }
}