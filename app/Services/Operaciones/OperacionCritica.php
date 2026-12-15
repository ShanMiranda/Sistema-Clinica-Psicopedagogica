<?php

namespace App\Services\Operaciones;

use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;

/**
 * Operación que requiere autorización del coordinador. Cada operación sabe validar su
 * carga (el cambio exacto), describirla y ejecutarla dentro de una transacción.
 */
interface OperacionCritica
{
    public function etiqueta(): string;

    /** Registro sobre el que se actúa. */
    public function objetivo(array $carga): Model;

    /** Lanza ValidationException o 403 si la carga no es válida para este actor. */
    public function validarCarga(array $carga, Usuario $actor): void;

    /**
     * Valores actuales de lo que la operación cambiaría (sin contenido clínico). Se guardan al
     * solicitar y se comparan al aprobar: si difieren, el registro cambió y no se aplica.
     */
    public function valoresActuales(array $carga): array;

    /** Resumen legible del cambio para la pantalla de aprobación. */
    public function describir(array $carga): array;

    public function ejecutar(array $carga, Usuario $actor, SolicitudAutorizacion $autorizacion): mixed;
}