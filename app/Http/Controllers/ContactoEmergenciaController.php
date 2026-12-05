<?php

namespace App\Http\Controllers;

use App\Models\ContactoEmergenciaPersonal;
use App\Models\Usuario;
use App\Services\Auditoria;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Contactos de emergencia del personal (1 a 3 por persona).
 * Los edita el propio colaborador desde «Mi perfil» o la coordinación (permiso personal.gestionar).
 * Son datos de contacto, no de identidad: no requieren autorización, pero quedan auditados.
 */
class ContactoEmergenciaController extends Controller
{
    public function store(Request $request, Usuario $usuario)
    {
        $this->autorizar($request->user(), $usuario);
        $perfil = $usuario->perfil;
        abort_unless($perfil, 404);
        $datos = $request->validate(ContactoEmergenciaPersonal::reglas(), $this->mensajes());

        DB::transaction(function () use ($perfil, $datos, $usuario) {
            // Bloqueo del perfil para que dos envíos simultáneos no superen el máximo.
            $perfil->newQuery()->whereKey($perfil->id)->lockForUpdate()->first();
            if ($perfil->contactosEmergencia()->count() >= ContactoEmergenciaPersonal::MAXIMO) {
                throw ValidationException::withMessages(['nombre' => 'Solo se pueden registrar '.ContactoEmergenciaPersonal::MAXIMO.' contactos de emergencia.']);
            }
            $contacto = $perfil->contactosEmergencia()->create($datos);
            Auditoria::registrar('crear', 'personal', "Contacto de emergencia agregado a {$usuario->nombre_completo}", $contacto, null, $datos);
        });

        return $this->volver($request, $usuario, 'Contacto de emergencia agregado.');
    }

    public function update(Request $request, ContactoEmergenciaPersonal $contacto)
    {
        $usuario = $contacto->perfil->usuario;
        $this->autorizar($request->user(), $usuario);
        $contacto->fill($request->validate(ContactoEmergenciaPersonal::reglas(), $this->mensajes()));
        [$antes, $despues] = Auditoria::diferencias($contacto);
        $contacto->save();
        if ($despues) {
            Auditoria::registrar('actualizar', 'personal', "Contacto de emergencia de {$usuario->nombre_completo} actualizado", $contacto, $antes, $despues);
        }

        return $this->volver($request, $usuario, 'Contacto de emergencia actualizado.');
    }

    public function destroy(Request $request, ContactoEmergenciaPersonal $contacto)
    {
        $usuario = $contacto->perfil->usuario;
        $this->autorizar($request->user(), $usuario);
        if ($contacto->perfil->contactosEmergencia()->count() <= 1) {
            throw ValidationException::withMessages(['contacto' => 'Debe quedar al menos un contacto de emergencia. Agrega otro antes de eliminar este.']);
        }
        Auditoria::registrar('eliminar', 'personal', "Contacto de emergencia de {$usuario->nombre_completo} eliminado", $contacto,
            $contacto->only(['nombre', 'apellido_paterno', 'apellido_materno', 'parentesco', 'telefono']));
        $contacto->delete();

        return $this->volver($request, $usuario, 'Contacto de emergencia eliminado.');
    }

    private function autorizar(Usuario $actor, Usuario $usuario): void
    {
        abort_unless($actor->id === $usuario->id || $actor->tienePermiso('personal.gestionar'), 403);
    }

    private function volver(Request $request, Usuario $usuario, string $mensaje)
    {
        $destino = $request->user()->id === $usuario->id ? route('perfil.show') : route('personal.show', $usuario);

        return redirect()->to($destino.'#contactos')->with('exito', $mensaje);
    }

    private function mensajes(): array
    {
        return ['telefono.regex' => 'El teléfono debe tener de 8 a 20 dígitos (se permiten espacios, +, paréntesis y guiones).'];
    }
}