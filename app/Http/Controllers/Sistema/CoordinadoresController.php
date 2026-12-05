<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Auditoria;
use App\Services\DosFactores;
use App\Services\Notificador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gestión de coordinadores (decisión R3): solo Root crea coordinadores o asigna/retira el rol.
 * Las contraseñas temporales se muestran una sola vez; la contraseña de seguridad no se ve nunca:
 * al restablecerla, el coordinador debe definir una nueva al entrar.
 */
class CoordinadoresController extends Controller
{
    public function index(Request $request)
    {
        $rol = Rol::where('clave', 'coordinador')->firstOrFail();

        return view('sistema.coordinadores', [
            'coordinadores' => Usuario::conRol('coordinador')->with('perfil', 'roles')->orderBy('id')->get(),
            'candidatos' => Usuario::deLaClinica()->activos()->whereDoesntHave('roles', fn ($r) => $r->where('roles.id', $rol->id))
                ->with('perfil', 'roles')->get()->sortBy('nombre_completo'),
            'temporal' => $request->session()->get('sistema.temporal'),
        ]);
    }

    /** Alta de un coordinador nuevo con contraseña temporal (debe cambiarla y definir su contraseña de seguridad). */
    public function store(Request $request)
    {
        $d = $request->validate([
            'correo' => ['required', 'email', 'max:160', 'unique:usuarios,correo'],
            'nombre' => ['required', 'string', 'max:80'],
            'apellido_paterno' => ['required', 'string', 'max:80'],
            'apellido_materno' => ['nullable', 'string', 'max:80'],
        ]);
        $temporal = $this->contrasenaTemporal();
        $u = DB::transaction(function () use ($d, $temporal, $request) {
            $u = new Usuario(['correo' => $d['correo']]);
            $u->contrasena = $temporal;
            $u->estado = 'activa';
            $u->debe_cambiar_contrasena = true;
            $u->save();
            $u->perfil()->create(['nombre' => $d['nombre'], 'apellido_paterno' => $d['apellido_paterno'], 'apellido_materno' => $d['apellido_materno'] ?? null, 'tipo_perfil' => 'profesional']);
            $u->roles()->attach(Rol::where('clave', 'coordinador')->value('id'), ['asignado_por' => $request->user()->id, 'asignado_en' => now()]);
            Auditoria::registrar('crear_coordinador', 'sistema', "Coordinador creado desde la consola técnica: {$u->correo}", $u, null, ['correo' => $u->correo, 'roles' => ['coordinador']]);
            Notificador::aCoordinadores('sistema.coordinador', 'Nuevo coordinador', "El equipo técnico dio de alta a {$d['nombre']} {$d['apellido_paterno']} como coordinador(a).");

            return $u;
        });

        return redirect()->route('sistema.coordinadores')
            ->with('sistema.temporal', ['correo' => $u->correo, 'contrasena' => $temporal])
            ->with('exito', 'Coordinador creado. Entrégale la contraseña temporal por un medio seguro: deberá cambiarla y definir su contraseña de seguridad al entrar.');
    }

    /** Asigna el rol de Coordinador a una cuenta activa de la clínica. */
    public function elevar(Request $request)
    {
        $d = $request->validate(['usuario_id' => ['required', 'integer'], 'justificacion' => ['required', 'string', 'min:10', 'max:1000']], [], ['justificacion' => 'justificación']);
        $u = Usuario::deLaClinica()->activos()->findOrFail($d['usuario_id']);
        if ($u->esCoordinador()) {
            return back()->with('aviso', 'La cuenta ya es de coordinador.');
        }
        DB::transaction(function () use ($u, $d, $request) {
            $antes = $u->roles()->pluck('clave')->all();
            $u->roles()->attach(Rol::where('clave', 'coordinador')->value('id'), ['asignado_por' => $request->user()->id, 'asignado_en' => now()]);
            Auditoria::registrar('asignar_roles', 'sistema', "Rol de Coordinador asignado a {$u->correo} desde la consola técnica", $u,
                ['roles' => $antes], ['roles' => array_merge($antes, ['coordinador'])], $d['justificacion']);
            Notificador::enviar($u, 'cuenta.roles', 'Ahora eres coordinador(a)', 'Se te asignó el rol de Coordinador. La primera vez deberás definir tu contraseña de seguridad.', route('panel'), $u);
            Notificador::aCoordinadores('sistema.coordinador', 'Nuevo coordinador', "El equipo técnico asignó el rol de Coordinador a {$u->nombre_completo}.");
        });

        return back()->with('exito', "{$u->nombre_completo} ahora tiene el rol de Coordinador.");
    }

    public function retirar(Request $request, Usuario $cuenta)
    {
        $d = $request->validate(['justificacion' => ['required', 'string', 'min:10', 'max:1000']], [], ['justificacion' => 'justificación']);
        $this->exigirCoordinador($cuenta);
        if (Usuario::activos()->conRol('coordinador')->where('id', '<>', $cuenta->id)->doesntExist()) {
            throw ValidationException::withMessages(['justificacion' => 'No se puede retirar el rol al último coordinador activo.']);
        }
        if ($cuenta->roles()->count() < 2) {
            throw ValidationException::withMessages(['justificacion' => 'La cuenta se quedaría sin roles: primero asígnale otro rol desde «Personal» o suspéndela.']);
        }
        DB::transaction(function () use ($cuenta, $d) {
            $antes = $cuenta->roles()->pluck('clave')->all();
            $cuenta->roles()->detach(Rol::where('clave', 'coordinador')->value('id'));
            $cuenta->forceFill(['contrasena_seguridad' => null, 'contrasena_seguridad_definida_en' => null])->save();
            Auditoria::registrar('asignar_roles', 'sistema', "Rol de Coordinador retirado a {$cuenta->correo} desde la consola técnica", $cuenta,
                ['roles' => $antes], ['roles' => array_values(array_diff($antes, ['coordinador']))], $d['justificacion']);
            Notificador::aCoordinadores('sistema.coordinador', 'Cambio de coordinadores', "El equipo técnico retiró el rol de Coordinador a {$cuenta->nombre_completo}.");
        });

        return back()->with('exito', 'Rol de Coordinador retirado.');
    }

    public function restablecerAcceso(Request $request, Usuario $cuenta)
    {
        $this->exigirCoordinador($cuenta);
        $temporal = $this->contrasenaTemporal();
        DB::transaction(function () use ($cuenta, $temporal) {
            $cuenta->contrasena = $temporal;
            $cuenta->debe_cambiar_contrasena = true;
            $cuenta->save();
            DB::table('sessions')->where('user_id', $cuenta->id)->delete();
            Auditoria::registrar('restablecer_contrasena', 'sistema', "Contraseña de acceso de {$cuenta->correo} restablecida desde la consola técnica", $cuenta);
        });

        return back()->with('sistema.temporal', ['correo' => $cuenta->correo, 'contrasena' => $temporal])
            ->with('exito', 'Contraseña de acceso restablecida. Entrégala por un medio seguro; deberá cambiarla al entrar.');
    }

    /** La contraseña de seguridad no se muestra ni se elige aquí: se borra y el coordinador define una nueva al entrar. */
    public function restablecerSeguridad(Request $request, Usuario $cuenta)
    {
        $this->exigirCoordinador($cuenta);
        $cuenta->forceFill(['contrasena_seguridad' => null, 'contrasena_seguridad_definida_en' => null])->save();
        DB::table('sessions')->where('user_id', $cuenta->id)->delete();
        Auditoria::registrar('restablecer_seguridad', 'sistema', "Contraseña de seguridad de {$cuenta->correo} restablecida desde la consola técnica", $cuenta);

        return back()->with('exito', 'Contraseña de seguridad restablecida: el coordinador definirá una nueva la próxima vez que entre.');
    }

    /** Para un coordinador que perdió su teléfono: desactiva su segundo factor (podrá activarlo de nuevo en Mi perfil). */
    public function quitarDosFactores(Request $request, Usuario $cuenta, DosFactores $dosFactores)
    {
        $this->exigirCoordinador($cuenta);
        $d = $request->validate(['justificacion' => ['required', 'string', 'min:10', 'max:1000']], [], ['justificacion' => 'justificación']);
        $dosFactores->desactivar($cuenta);
        Auditoria::registrar('desactivar_dos_factores', 'sistema', "Segundo factor de {$cuenta->correo} desactivado desde la consola técnica", $cuenta, null, null, $d['justificacion']);
        Notificador::enviar($cuenta, 'cuenta.dos_factores', 'Segundo factor desactivado', 'El equipo técnico desactivó tu segundo factor. Puedes activarlo de nuevo en «Mi perfil».', route('perfil.show'), $cuenta);

        return back()->with('exito', 'Segundo factor desactivado.');
    }

    /** Aviso a todos los coordinadores (p. ej. mantenimiento programado). */
    public function notificar(Request $request)
    {
        $d = $request->validate(['titulo' => ['required', 'string', 'max:120'], 'mensaje' => ['required', 'string', 'max:1000']]);
        Notificador::aCoordinadores('sistema.aviso', $d['titulo'], $d['mensaje']);
        Auditoria::registrar('avisar_coordinadores', 'sistema', "Aviso enviado a los coordinadores: {$d['titulo']}");

        return back()->with('exito', 'Aviso enviado a los coordinadores.');
    }

    private function exigirCoordinador(Usuario $cuenta): void
    {
        abort_unless($cuenta->esCoordinador(), 404);
    }

    /** 14 caracteres con mayúsculas, minúsculas y números (sin caracteres ambiguos). */
    private function contrasenaTemporal(): string
    {
        $alfabeto = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        do {
            $c = '';
            for ($i = 0; $i < 14; $i++) {
                $c .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
        } while (! preg_match('/[A-Z]/', $c) || ! preg_match('/[a-z]/', $c) || ! preg_match('/\d/', $c));

        return $c;
    }
}