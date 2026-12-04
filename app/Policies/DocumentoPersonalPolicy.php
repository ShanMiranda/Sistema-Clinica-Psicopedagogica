<?php

namespace App\Policies;

use App\Models\DocumentoPersonal;
use App\Models\Usuario;

/** RN09: los documentos del personal solo los consulta el Coordinador. */
class DocumentoPersonalPolicy
{
    public function ver(Usuario $u, DocumentoPersonal $d): bool
    {
        return $u->tienePermiso('personal.documentos.ver');
    }
}