<?php

namespace App\Policies;

use App\Models\EvidenciaBitacora;
use App\Models\Usuario;
use Illuminate\Support\Facades\Gate;

class EvidenciaBitacoraPolicy
{
    public function ver(Usuario $u, EvidenciaBitacora $e): bool
    {
        return Gate::forUser($u)->allows('verBitacora', $e->bitacora->cita);
    }

    public function eliminar(Usuario $u, EvidenciaBitacora $e): bool
    {
        return $e->bitacora->autor_id === $u->id && $u->tienePermiso('bitacora.registrar');
    }
}