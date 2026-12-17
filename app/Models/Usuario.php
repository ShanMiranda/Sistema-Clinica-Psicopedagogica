<?php

namespace App\Models;

use App\Mail\RestablecerContrasena;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;





class Usuario extends Authenticatable
{
    public const ESTADOS = ['pendiente' => 'Pendiente', 'activa' => 'Activa', 'rechazada' => 'Rechazada', 'suspendida' => 'Suspendida'];

    protected $table = 'usuarios';

    protected $authPasswordName = 'contrasena';

    protected $fillable = ['correo', 'contrasena', 'estado', 'debe_cambiar_contrasena', 'color_tema'];

    protected $hidden = ['contrasena', 'contrasena_seguridad', 'remember_token', 'dos_factores_secreto', 'dos_factores_recuperacion'];

    /** Caché por petición de las claves de permisos. */
    private ?Collection $clavesPermisos = null;

    private ?Collection $clavesRoles = null;

    protected function casts(): array
    {
        return [
            'contrasena' => 'hashed',
            'contrasena_seguridad' => 'hashed',
            'contrasena_seguridad_definida_en' => 'datetime',
            'estado_cambiado_en' => 'datetime',
            'ultimo_acceso_en' => 'datetime',
            'debe_cambiar_contrasena' => 'boolean',
            'dos_factores_secreto' => 'encrypted',
            'dos_factores_activado_en' => 'datetime',
            'dos_factores_recuperacion' => 'array',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'contrasena';
    }

    // ---------------------------------------------------------------- Relaciones

    public function perfil(): HasOne
    {
        return $this->hasOne(PerfilPersonal::class, 'usuario_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_usuario', 'usuario_id', 'rol_id')
            ->withPivot(['asignado_por', 'asignado_en']);
    }

    public function solicitudesRegistro(): HasMany
    {
        return $this->hasMany(SolicitudRegistro::class, 'usuario_id');
    }

    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class, 'usuario_id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionPaciente::class, 'usuario_id');
    }

    public function participaciones(): HasMany
    {
        return $this->hasMany(ParticipanteCita::class, 'usuario_id');
    }

    // ---------------------------------------------------------------- RBAC

    public function clavesRoles(): Collection
    {
        return $this->clavesRoles ??= $this->roles()->orderBy('prioridad')->pluck('clave');
    }

    public function clavesPermisos(): Collection
    {
        return $this->clavesPermisos ??= Permiso::query()
            ->join('rol_permiso', 'rol_permiso.permiso_id', '=', 'permisos.id')
            ->join('rol_usuario', 'rol_usuario.rol_id', '=', 'rol_permiso.rol_id')
            ->where('rol_usuario.usuario_id', $this->id)
            ->distinct()
            ->pluck('permisos.clave');
    }

    public function tieneRol(string ...$claves): bool
    {
        return $this->clavesRoles()->intersect($claves)->isNotEmpty();
    }

    public function tienePermiso(string $clave): bool
    {
        return $this->estado === 'activa' && $this->clavesPermisos()->contains($clave);
    }

    public function tieneAlgunPermiso(string ...$claves): bool
    {
        foreach ($claves as $clave) {
            if ($this->tienePermiso($clave)) {
                return true;
            }
        }

        return false;
    }

    /** Permisos del rol activo para presentación; la autorización efectiva sigue usando tienePermiso(). */
    public function tienePermisoEnRol(string $clave): bool
    {
        return $this->estado === 'activa'
            && ($this->rolActivo()?->permisos->contains('clave', $clave) ?? false);
    }

    public function tieneAlgunPermisoEnRol(string ...$claves): bool
    {
        return $this->estado === 'activa'
            && ($this->rolActivo()?->permisos->whereIn('clave', $claves)->isNotEmpty() ?? false);
    }

    /** Limpia la caché por petición (tras cambiar roles). */
    public function refrescarPermisos(): void
    {
        $this->clavesPermisos = null;
        $this->clavesRoles = null;
        $this->unsetRelation('roles');
    }

    /** Cuenta técnica única (rol «root»). No tiene roles clínicos ni de la clínica. */
    public function esRoot(): bool
    {
        return $this->tieneRol('root');
    }

    public function tieneDosFactores(): bool
    {
        return $this->dos_factores_activado_en !== null && $this->dos_factores_secreto !== null;
    }


    public function getEmailForPasswordReset(): string
    {
        return $this->correo;
    }

    public function sendPasswordResetNotification($token): void
    {
        Mail::to($this->correo)->send(new RestablecerContrasena($this, $token));
    }

    public function esCoordinador(): bool
    {
        return $this->tieneRol('coordinador');
    }

    /** Tiene al menos un rol que atiende pacientes (Titular, Terapeuta o Co-terapeuta). */
    public function tieneRolClinico(): bool
    {
        return $this->roles->contains('es_clinico', true);
    }

    public function puedeSerResponsable(): bool
    {
        return $this->tieneRol(...config('clinica.roles_responsables'));
    }

    /**
     * Atiende pacientes: tiene un rol clínico o puede ser responsable de citas
     * (incluye al Coordinador que también lleva casos). Define si ve «Mi práctica clínica».
     */
    public function tienePracticaClinica(): bool
    {
        return $this->tieneRolClinico() || $this->puedeSerResponsable();
    }

    /** Pacientes con asignación ACTIVA a este usuario (no depende de permisos de consulta global). */
    public function pacientesAsignadosActivos(): int
    {
        return AsignacionPaciente::where('usuario_id', $this->id)->where('estado', 'activa')
            ->whereHas('paciente')->count();
    }

    /** Rol con el que el usuario está actuando (selector "Actuando como…"). */
    public function rolActivo(): ?Rol
    {
        $clave = session('rol_activo');
        $roles = $this->roles->sortBy('prioridad');

        return $roles->firstWhere('clave', $clave) ?? $roles->first();
    }

    // ---------------------------------------------------------------- Presentación

    public function getNombreCompletoAttribute(): string
    {
        $p = $this->perfil;

        return $p ? trim("{$p->nombre} {$p->apellido_paterno} {$p->apellido_materno}") : $this->correo;
    }

    public function getNombreCortoAttribute(): string
    {
        $p = $this->perfil;

        return $p ? "{$p->nombre} {$p->apellido_paterno}" : $this->correo;
    }

    public function getInicialesAttribute(): string
    {
        $p = $this->perfil;

        return $p ? mb_strtoupper(mb_substr($p->nombre, 0, 1).mb_substr($p->apellido_paterno, 0, 1)) : mb_strtoupper(mb_substr($this->correo, 0, 2));
    }

    public function scopeActivos(Builder $q): Builder
    {
        return $q->where('estado', 'activa');
    }

    public function scopeConRol(Builder $q, string ...$claves): Builder
    {
        return $q->whereHas('roles', fn ($r) => $r->whereIn('clave', $claves));
    }

    /** Excluye la cuenta Root de directorios, listados de especialistas y notificaciones de la clínica. */
    public function scopeDeLaClinica(Builder $q): Builder
    {
        return $q->whereDoesntHave('roles', fn ($r) => $r->whereIn('clave', config('clinica.roles_tecnicos')));
    }
}