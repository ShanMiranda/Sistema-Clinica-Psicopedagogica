<?php

namespace App\Services\Operaciones;

use App\Models\BitacoraClinica;
use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Services\Bitacoras;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** Corrección de una bitácora registrada fuera del plazo permitido al autor. */
class CorregirBitacoraFueraPlazo implements OperacionCritica
{
    public function __construct(private Bitacoras $bitacoras) {}

    public function etiqueta(): string
    {
        return 'Corregir una bitácora clínica fuera del plazo';
    }

    public function objetivo(array $carga): Model
    {
        return BitacoraClinica::findOrFail($carga['bitacora_id']);
    }

    public function validarCarga(array $carga, Usuario $actor): void
    {
        $b = $this->objetivo($carga);
        abort_unless($b->autor_id === $actor->id && $actor->tienePermiso('bitacora.registrar'), 403, 'Solo el autor de la bitácora puede corregirla.');
        if (! $b->estaRegistrada()) {
            throw ValidationException::withMessages(['bitacora' => 'La bitácora aún es un borrador y puede editarse directamente.']);
        }
    }

    /** Solo la versión: el contenido clínico no se copia a la solicitud. */
    public function valoresActuales(array $carga): array
    {
        return ['version' => $this->objetivo($carga)->version];
    }

    public function describir(array $carga): array
    {
        $b = $this->objetivo($carga)->load('paciente', 'cita');

        return [
            'Bitácora' => "Sesión del {$b->cita->inicia_en->format('d/m/Y')} · versión {$b->version}",
            'Campos que cambian' => collect(BitacoraClinica::CAMPOS_CLINICOS)
                ->filter(fn ($c) => (string) ($carga['campos'][$c] ?? '') !== (string) $b->{$c})
                ->map(fn ($c) => str_replace('_', ' ', $c))->implode(', ') ?: 'Ninguno',
            'Justificación de la corrección' => $carga['justificacion_correccion'] ?? '',
        ];
    }

    public function ejecutar(array $carga, Usuario $actor, SolicitudAutorizacion $autorizacion): mixed
    {
        return $this->bitacoras->corregir($this->objetivo($carga), $carga['campos'], $actor, $carga['justificacion_correccion'], $autorizacion->id);
    }
}