<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PerfilPersonal extends Model
{
    public const MODALIDADES = ['matutino' => 'Matutino', 'vespertino' => 'Vespertino'];

    public const TIPOS = ['profesional' => 'Profesional', 'practicante' => 'Practicante (servicio social)'];

    protected $table = 'perfiles_personal';

    protected $guarded = ['id', 'usuario_id'];

    protected $casts = ['fecha_nacimiento' => 'date'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function contactosEmergencia(): HasMany
    {
        return $this->hasMany(ContactoEmergenciaPersonal::class, 'perfil_personal_id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(DocumentoPersonal::class, 'perfil_personal_id');
    }

    public function cursos(): HasMany
    {
        return $this->hasMany(CursoPersonal::class, 'perfil_personal_id');
    }

    public function areas(): BelongsToMany
    {
        return $this->belongsToMany(AreaClinica::class, 'perfil_area_clinica', 'perfil_personal_id', 'area_clinica_id');
    }

    /**
     * Situación de cada documento obligatorio (config clinica.documentos_requeridos):
     * aprobado, en_revision, rechazado (el último enviado fue rechazado) o faltante.
     *
     * @return array<string, array{etiqueta: string, estado: string, documento: ?DocumentoPersonal}>
     */
    public function expedienteDocumental(): array
    {
        $vigentes = $this->documentos()->orderByDesc('id')->get()->groupBy('tipo');
        $resultado = [];
        foreach (config('clinica.documentos_requeridos') as $tipo => $etiqueta) {
            $docs = $vigentes->get($tipo, collect());
            $doc = $docs->firstWhere('estado_revision', 'aprobado') ?? $docs->firstWhere('estado_revision', 'en_revision') ?? $docs->first();
            $resultado[$tipo] = ['etiqueta' => $etiqueta, 'estado' => $doc?->estado_revision ?? 'faltante', 'documento' => $doc];
        }

        return $resultado;
    }

    /** Número de documentos obligatorios sin una versión aprobada. */
    public function documentosPendientes(): int
    {
        return collect($this->expedienteDocumental())->where('estado', '!=', 'aprobado')->count();
    }

    public function getEdadAttribute(): ?int
    {
        return $this->fecha_nacimiento?->age;
    }
}