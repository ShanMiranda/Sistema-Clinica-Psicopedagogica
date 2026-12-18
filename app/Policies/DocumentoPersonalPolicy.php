<?php

namespace App\Policies;

use App\Models\DocumentoPersonal;
use App\Models\Usuario;


class DocumentoPersonalPolicy
{
    public function ver(Usuario $u, DocumentoPersonal $d): bool
    {
        return $u->tienePermiso('personal.documentos.ver');
    }
}