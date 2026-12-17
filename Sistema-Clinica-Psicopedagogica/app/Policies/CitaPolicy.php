<?php

namespace App\Policies;

use App\Models\Cita;
use App\Models\Usuario;
use Illuminate\Support\Facades\Gate;

class CitaPolicy
{
    public function ver(Usuario $u, Cita $c): bool
    {
        return $u->tienePermiso('calendario.general') || $c->participa($u);
    }

    public function editar(Usuario $u, Cita $c): bool
    {
        return $u->tienePermiso('citas.reagendar') && $c->estado === 'programada' && ! $c->estaProtegida();
    }

    public function reagendar(Usuario $u, Cita $c): bool
    {
        return $u->tienePermiso('citas.reagendar') && $c->estado === 'programada';
    }

    public function corregir(Usuario $u, Cita $c): bool
    {
        return $u->tienePermiso('citas.reagendar') && $c->estaProtegida() && ! in_array($c->estado, ['cancelada', 'reagendada'], true);
    }

    public function cancelar(Usuario $u, Cita $c): bool
    {
        return $u->tienePermiso('citas.cancelar') && $c->estado === 'programada';
    }

    /**
     * Asistencia: quien tiene el permiso general (Coordinador) o el responsable de la cita
     * («quien es responsable, registra»). El Administrativo agenda, pero no registra asistencia.
     */
    public function registrarAsistencia(Usuario $u, Cita $c): bool
    {
        $puede = $u->tienePermiso('citas.asistencia')
            || ($u->tienePermiso('bitacora.registrar') && $c->idResponsable() === $u->id);

        return $puede && in_array($c->estado, ['programada', 'en_curso', 'inasistencia'], true);
    }

    /** Solo el terapeuta responsable registra la bitácora. */
    public function registrarBitacora(Usuario $u, Cita $c): bool
    {
        return $u->tienePermiso('bitacora.registrar') && $c->idResponsable() === $u->id;
    }

    /** Lectura de la bitácora de esta sesión. */
    public function verBitacora(Usuario $u, Cita $c): bool
    {
        if ($c->idResponsable() === $u->id && $u->tienePermiso('bitacora.registrar')) {
            return true;
        }
        if ($c->participa($u) && $u->tienePermiso('expediente_clinico.ver_participacion')) {
            return true;
        }

        return Gate::forUser($u)->allows('verClinico', $c->paciente);
    }

    public function observar(Usuario $u, Cita $c): bool
    {
        return $u->tienePermiso('bitacora.observar') && $c->idCoterapeuta() !== null && $c->participa($u)
            && ! in_array($c->estado, ['cancelada', 'reagendada', 'inasistencia'], true);
    }
}