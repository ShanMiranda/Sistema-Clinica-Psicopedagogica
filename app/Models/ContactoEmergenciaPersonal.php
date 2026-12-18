<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactoEmergenciaPersonal extends Model
{
    protected $table = 'contactos_emergencia_personal';

    
    public const MAXIMO = 3;

    protected $guarded = ['id'];

    
    public static function reglas(string $prefijo = ''): array
    {
        return [
            $prefijo.'nombre' => ['required', 'string', 'max:80'],
            $prefijo.'apellido_paterno' => ['nullable', 'string', 'max:80'],
            $prefijo.'apellido_materno' => ['nullable', 'string', 'max:80'],
            $prefijo.'parentesco' => ['required', 'string', 'max:40'],
            $prefijo.'telefono' => ['required', 'regex:/^[0-9 +()-]{8,20}$/'],
        ];
    }

    public function perfil(): BelongsTo
    {
        return $this->belongsTo(PerfilPersonal::class, 'perfil_personal_id');
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombre} {$this->apellido_paterno} {$this->apellido_materno}");
    }
}