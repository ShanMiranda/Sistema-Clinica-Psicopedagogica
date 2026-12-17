<?php

namespace App\Policies;

use App\Models\Paciente;
use App\Models\Usuario;

/**
 * Pertenencia sobre pacientes. Separa explícitamente:
 *  - información administrativa (datos generales, tutores, citas)
 *  - información clínica (bitácoras, cuestionario, evaluaciones, diagnósticos) → nunca Administrativo.
 */
class PacientePolicy
{
    public function estaAsignado(Usuario $u, Paciente $p): bool
    {
        return $p->asignaciones()->where('usuario_id', $u->id)->where('estado', 'activa')->exists();
    }

    public function participaEnCitas(Usuario $u, Paciente $p): bool
    {
        return $p->citas()->whereHas('participantes', fn ($q) => $q->where('usuario_id', $u->id))->exists();
    }

    /** Datos administrativos del expediente. */
    public function ver(Usuario $u, Paciente $p): bool
    {
        if ($u->tienePermiso('pacientes.ver_todos')) {
            return true;
        }
        if ($u->tieneAlgunPermiso('pacientes.ver_asignados', 'expediente_clinico.ver_asignados') && $this->estaAsignado($u, $p)) {
            return true;
        }

        return $u->tienePermiso('expediente_clinico.ver_participacion') && $this->participaEnCitas($u, $p);
    }

    /** Expediente clínico completo: historial de seguimiento, cuestionario, evaluaciones. */
    public function verClinico(Usuario $u, Paciente $p): bool
    {
        if ($u->tienePermiso('expediente_clinico.ver_todos')) {
            return true;
        }

        return $u->tienePermiso('expediente_clinico.ver_asignados') && $this->estaAsignado($u, $p);
    }

    public function editar(Usuario $u, Paciente $p): bool
    {
        if (! $u->tienePermiso('pacientes.editar') || $p->trashed()) {
            return false;
        }

        return $u->tienePermiso('pacientes.ver_todos') || $this->estaAsignado($u, $p);
    }

    public function cambiarEstado(Usuario $u, Paciente $p): bool
    {
        return $u->tienePermiso('pacientes.suspender');
    }

    public function asignar(Usuario $u, Paciente $p): bool
    {
        return $u->tienePermiso('pacientes.asignaciones');
    }

    public function registrarCuestionario(Usuario $u, Paciente $p): bool
    {
        return $u->tienePermiso('cuestionario.registrar') && $this->verClinico($u, $p) && $p->estado_expediente === 'activo';
    }

    public function aplicarEvaluacion(Usuario $u, Paciente $p): bool
    {
        return $u->tienePermiso('evaluaciones.aplicar') && $this->verClinico($u, $p) && $p->estado_expediente === 'activo';
    }

    /**
     * Plan de intervención. Decisión de la clínica: lo consulta cualquier usuario de la clínica.
     */
    public function verPlanIntervencion(Usuario $u, Paciente $p): bool
    {
        return true;
    }

    /** Sube o sustituye el plan: coordinación y especialistas asignados con expediente activo. */
    public function subirPlanIntervencion(Usuario $u, Paciente $p): bool
    {
        return $p->estado_expediente === 'activo' && ($u->esCoordinador() || $this->estaAsignado($u, $p));
    }
}