<?php

namespace App\Rules;

use App\Support\Curp as CurpSoporte;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Regla única de CURP para personal y pacientes.
 * Uso: ['curp' => ['nullable', new Curp($fechaNacimiento, $sexo)]]
 * El valor debe llegar normalizado (CurpSoporte::normalizar) desde prepareForValidation o el controlador.
 */
class Curp implements ValidationRule
{
    public function __construct(private ?string $fechaNacimiento = null, private ?string $sexo = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('La CURP no es válida.');

            return;
        }
        $fecha = $this->fechaNacimiento && strtotime($this->fechaNacimiento) ? $this->fechaNacimiento : null;
        $sexo = in_array($this->sexo, ['femenino', 'masculino'], true) ? $this->sexo : null;
        $errores = CurpSoporte::errores($value, $fecha, $sexo);
        if ($errores) {
            $fail('La CURP no es válida: '.implode('; ', $errores).'.');
        }
    }
}