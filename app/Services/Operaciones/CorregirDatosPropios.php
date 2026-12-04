<?php

namespace App\Services\Operaciones;

use App\Models\Usuario;

/**
 * Solicitud del propio colaborador para corregir sus datos personales críticos desde «Mi perfil»
 * (correo de acceso, nombre, CURP, fecha de nacimiento). Reutiliza las validaciones y la ejecución
 * de EditarIdentidadPersonal; cambia solo quién puede pedirlo: únicamente el titular de la cuenta.
 */
class CorregirDatosPropios extends EditarIdentidadPersonal
{
    public function etiqueta(): string
    {
        return 'Corregir mis datos personales';
    }

    public function validarCarga(array $carga, Usuario $actor): void
    {
        abort_unless((int) ($carga['usuario_id'] ?? 0) === $actor->id, 403, 'Solo puedes solicitar la corrección de tus propios datos.');
        $this->validarCampos($carga);
    }
}