<?php

namespace App\Services\Operaciones;

use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Services\Auditoria;
use App\Services\Notificador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** RN07: reactivar una cuenta suspendida. */
class ReactivarCuenta implements OperacionCritica
{
    public function etiqueta(): string
    {
        return 'Reactivar una cuenta suspendida';
    }

    public function objetivo(array $carga): Model
    {
        return Usuario::findOrFail($carga['usuario_id']);
    }

    public function validarCarga(array $carga, Usuario $actor): void
    {
        abort_unless($actor->tienePermiso('personal.suspender'), 403);
        if ($this->objetivo($carga)->estado !== 'suspendida') {
            throw ValidationException::withMessages(['usuario' => 'La cuenta no está suspendida.']);
        }
    }

    public function valoresActuales(array $carga): array
    {
        return ['estado' => $this->objetivo($carga)->estado];
    }

    public function describir(array $carga): array
    {
        $u = $this->objetivo($carga)->load('perfil');

        return ['Colaborador' => $u->nombre_completo, 'Correo' => $u->correo, 'Motivo de la suspensión' => $u->motivo_estado ?? '—'];
    }

    public function ejecutar(array $carga, Usuario $actor, SolicitudAutorizacion $autorizacion): mixed
    {
        $u = $this->objetivo($carga);
        $u->update(['estado' => 'activa']);
        $u->forceFill(['motivo_estado' => null, 'estado_cambiado_por' => $actor->id, 'estado_cambiado_en' => now()])->save();
        Auditoria::registrar('reactivar', 'personal', "Reactivación de la cuenta de {$u->nombre_completo}", $u,
            ['estado' => 'suspendida'], ['estado' => 'activa'], $autorizacion->justificacion, $autorizacion->id, $actor);
        Notificador::aCoordinadores('personal.reactivado', 'Cuenta reactivada', "Se reactivó la cuenta de {$u->nombre_completo}.", route('personal.show', $u), $u);

        return $u;
    }
}