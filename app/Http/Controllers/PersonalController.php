<?php

namespace App\Http\Controllers;

use App\Http\Requests\PersonalRequest;
use App\Models\AreaClinica;
use App\Models\AuditoriaMovimiento;
use App\Models\BitacoraClinica;
use App\Models\Cita;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Auditoria;
use App\Services\Autorizaciones;
use App\Services\ConfirmacionCoordinador;
use App\Services\Notificador;
use App\Services\Operaciones\EditarIdentidadPersonal;
use App\Services\RegistroPersonal;
use App\Support\Curp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
php artisan make:controller PlanIntervencionController

class PersonalController extends Controller
{
    public function index(Request $request)
    {
        $usuarios = Usuario::with('perfil', 'roles')->deLaClinica()
            ->when($request->q, function ($q, $texto) {
                $q->where(fn ($w) => $w->where('correo', 'ilike', "%{$texto}%")
                    ->orWhereHas('perfil', fn ($p) => $p->whereRaw("(nombre || ' ' || apellido_paterno || ' ' || coalesce(apellido_materno,'')) ilike ?", ["%{$texto}%"])));
            })
            ->when($request->estado, fn ($q, $e) => $q->where('estado', $e))
            ->when($request->rol, fn ($q, $r) => $q->conRol($r))
            ->orderByRaw("CASE estado WHEN 'pendiente' THEN 0 WHEN 'activa' THEN 1 ELSE 2 END")
            ->orderBy('id')
            ->paginate(20)->withQueryString();

        return view('personal.index', [
            'usuarios' => $usuarios,
            'roles' => Rol::deLaClinica()->orderBy('prioridad')->get(),
            'conteo' => Usuario::deLaClinica()->selectRaw('estado, count(*) total')->groupBy('estado')->pluck('total', 'estado'),
        ]);
    }

    public function create()
    {
        return view('personal.form', ['usuario' => null, 'roles' => Rol::deLaClinica()->orderBy('prioridad')->get(), 'areas' => AreaClinica::activas()->get()]);
    }

    public function store(PersonalRequest $request, RegistroPersonal $registro)
    {
        $datos = $request->validated();
        if (in_array(Rol::where('clave', ConfirmacionCoordinador::CLAVE_ROL)->value('id'), array_map('intval', $datos['roles']), true)) {
            ConfirmacionCoordinador::exigir($request->user(), $request->input('contrasena_seguridad'));
        }
        $usuario = $registro->altaDirecta($datos, $datos['roles'], $request->user());

        return redirect()->route('personal.show', $usuario)->with('exito', 'Colaborador registrado. Deberá cambiar su contraseña temporal al iniciar sesión.');
    }

    public function show(Usuario $usuario)
    {
        $usuario->load('perfil.areas', 'perfil.contactosEmergencia', 'perfil.cursos.documento', 'roles', 'solicitudesRegistro.revisor.perfil');
        $documentos = $usuario->perfil?->documentos()->withTrashed()->latest()->get() ?? collect();
        $citas = Cita::with('paciente', 'participantes')->deUsuario($usuario->id)->latest('inicia_en')->limit(10)->get();
        $actividad = AuditoriaMovimiento::where('usuario_id', $usuario->id)->latest('created_at')->limit(15)->get();

        return view('personal.show', [
            'usuario' => $usuario, 'documentos' => $documentos, 'citas' => $citas, 'actividad' => $actividad,
            'roles' => Rol::deLaClinica()->orderBy('prioridad')->get(),
            'estadisticas' => [
                'pacientes' => $usuario->asignaciones()->where('estado', 'activa')->count(),
                'citas_mes' => Cita::deUsuario($usuario->id)->whereBetween('inicia_en', [now()->startOfMonth(), now()->endOfMonth()])->count(),
                'bitacoras' => BitacoraClinica::where('autor_id', $usuario->id)->where('estado', 'registrada')->count(),
            ],
        ]);
    }

    public function edit(Usuario $usuario)
    {
        return view('personal.form', ['usuario' => $usuario->load('perfil.areas'), 'roles' => Rol::deLaClinica()->orderBy('prioridad')->get(), 'areas' => AreaClinica::activas()->get()]);
    }

    
    public function update(PersonalRequest $request, Usuario $usuario)
    {
        $perfil = $usuario->perfil ?? $usuario->perfil()->make();
        $perfil->fill(collect($request->validated())->except(array_merge(EditarIdentidadPersonal::CAMPOS, ['roles', 'contrasena', 'areas']))->all());
        [$antes, $despues] = Auditoria::diferencias($perfil);
        DB::transaction(function () use ($perfil, $usuario, $request, $antes, $despues) {
            $perfil->usuario_id = $usuario->id;
            $perfil->save();
            $perfil->areas()->sync($request->validated('areas') ?? []);
            if ($despues) {
                Auditoria::registrar('actualizar', 'personal', "Actualización del perfil de {$usuario->nombre_completo}", $usuario, $antes, $despues);
            }
        });

        return redirect()->route('personal.show', $usuario)->with('exito', 'Perfil actualizado.');
    }

    
    public function identidad(Request $request, Usuario $usuario, Autorizaciones $autorizaciones)
    {
        $campos = $request->validate([
            'campos.correo' => ['required', 'email'],
            'campos.nombre' => ['required', 'string', 'max:80'],
            'campos.apellido_paterno' => ['required', 'string', 'max:80'],
            'campos.apellido_materno' => ['nullable', 'string', 'max:80'],
            'campos.curp' => ['nullable', 'string', 'max:24'],
            'campos.fecha_nacimiento' => ['nullable', 'date'],
        ])['campos'];
        $campos['curp'] = Curp::normalizar($campos['curp'] ?? null);
        $autorizaciones->procesar($request, 'personal.editar_identidad', ['usuario_id' => $usuario->id, 'campos' => $campos], $request->user());

        return redirect()->route('personal.show', $usuario)->with('exito', 'Datos críticos actualizados con autorización.');
    }

    public function roles(Request $request, Usuario $usuario)
    {
        $datos = $request->validate([
            'roles' => ['array'], 'roles.*' => ['integer', 'exists:roles,id'],
            'contrasena_seguridad' => ['nullable', 'string', 'max:255'],
        ]);
        $ids = array_map('intval', $datos['roles'] ?? []);
        if (array_diff($ids, Rol::idsAsignablesPor($request->user()))) {
            throw ValidationException::withMessages(['roles' => 'Alguno de los roles elegidos no se puede asignar desde la clínica.']);
        }
        
        $clavesAntes = $usuario->roles()->pluck('clave')->all();
        $clavesDespues = Rol::whereIn('id', $ids)->pluck('clave')->all();
        $cambiaCoordinador = ConfirmacionCoordinador::cambiaCoordinador($clavesAntes, $clavesDespues);
        if ($cambiaCoordinador) {
            ConfirmacionCoordinador::exigir($request->user(), $datos['contrasena_seguridad'] ?? null);
        }
        $coordinador = Rol::where('clave', 'coordinador')->value('id');
        if ($usuario->esCoordinador() && ! in_array($coordinador, $ids) && $this->esUltimoCoordinador($usuario)) {
            throw ValidationException::withMessages(['roles' => 'No puedes retirar el rol de Coordinador al último coordinador activo.']);
        }

        DB::transaction(function () use ($usuario, $ids, $request, $cambiaCoordinador) {
            $antes = $usuario->roles()->pluck('clave')->all();
            $actuales = $usuario->roles()->pluck('roles.id')->all();
            $usuario->roles()->detach(array_diff($actuales, $ids));
            foreach (array_diff($ids, $actuales) as $id) {
                $usuario->roles()->attach($id, ['asignado_por' => $request->user()->id, 'asignado_en' => now()]);
            }
            $usuario->refrescarPermisos();
            $despues = $usuario->roles()->pluck('clave')->all();
            if ($cambiaCoordinador) {
                $asignado = in_array(ConfirmacionCoordinador::CLAVE_ROL, $despues, true);
                Auditoria::registrar($asignado ? 'asignar_coordinador' : 'retirar_coordinador', 'personal', ($asignado ? 'Asignó' : 'Retiró').' el rol de Coordinador a '.$usuario->nombre_completo, $usuario, ['roles' => $antes], ['roles' => $despues]);
            }
            if ($antes != $despues) {
                Auditoria::registrar('asignar_roles', 'personal', "Cambio de roles de {$usuario->nombre_completo}", $usuario, ['roles' => $antes], ['roles' => $despues]);
                Notificador::aCoordinadores('personal.roles', 'Cambio de roles', "Roles de {$usuario->nombre_completo}: ".(implode(', ', $despues) ?: 'ninguno').'.', route('personal.show', $usuario), $usuario);
                Notificador::enviar($usuario, 'cuenta.roles', 'Tus roles cambiaron', 'Roles actuales: '.(Rol::whereIn('clave', $despues)->pluck('nombre')->implode(', ') ?: 'ninguno').'.', route('panel'), $usuario);
            }
        });

        return back()->with('exito', 'Roles actualizados.');
    }

  
    public function suspender(Request $request, Usuario $usuario)
    {
        $motivo = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:1000']])['motivo'];
        if ($usuario->id === $request->user()->id) {
            throw ValidationException::withMessages(['motivo' => 'No puedes suspender tu propia cuenta.']);
        }
        if ($usuario->esCoordinador() && $this->esUltimoCoordinador($usuario)) {
            throw ValidationException::withMessages(['motivo' => 'No puedes suspender al último coordinador activo.']);
        }
        if ($usuario->estado !== 'activa') {
            throw ValidationException::withMessages(['motivo' => 'Solo se pueden suspender cuentas activas.']);
        }

        DB::transaction(function () use ($usuario, $motivo, $request) {
            $usuario->forceFill(['estado' => 'suspendida', 'motivo_estado' => $motivo, 'estado_cambiado_por' => $request->user()->id, 'estado_cambiado_en' => now()])->save();
            DB::table('sessions')->where('user_id', $usuario->id)->delete();
            $futuras = Cita::deUsuario($usuario->id)->where('estado', 'programada')->where('inicia_en', '>', now())->count();
            Auditoria::registrar('suspender', 'personal', "Suspensión de la cuenta de {$usuario->nombre_completo}", $usuario, ['estado' => 'activa'], ['estado' => 'suspendida'], $motivo);
            Notificador::aCoordinadores('personal.suspendido', 'Cuenta suspendida', "Se suspendió la cuenta de {$usuario->nombre_completo}.".($futuras ? " Tiene {$futuras} cita(s) futura(s) por reasignar." : ''), route('personal.show', $usuario), $usuario);
            if ($futuras) {
                Notificador::aAdministrativos('personal.suspendido', 'Citas por reasignar', "{$usuario->nombre_completo} fue dado(a) de baja y tiene {$futuras} cita(s) futura(s) por reasignar.", route('calendario'), $usuario);
            }
        });

        return back()->with('exito', 'Cuenta suspendida. Sus sesiones abiertas se cerraron.');
    }

    public function reactivar(Request $request, Usuario $usuario, Autorizaciones $autorizaciones)
    {
        $autorizaciones->procesar($request, 'personal.reactivar', ['usuario_id' => $usuario->id], $request->user());

        return back()->with('exito', 'Cuenta reactivada.');
    }

   
    public function restablecer(Request $request, Usuario $usuario)
    {
        $datos = $request->validate(['temporal' => ['required', Password::min(10)->letters()->numbers()]], [], ['temporal' => 'contraseña temporal']);
        $usuario->contrasena = $datos['temporal'];
        $usuario->debe_cambiar_contrasena = true;
        $usuario->save();
        DB::table('sessions')->where('user_id', $usuario->id)->delete();
        Auditoria::registrar('restablecer_contrasena', 'personal', "Contraseña temporal asignada a {$usuario->nombre_completo}", $usuario);

        return back()->with('exito', 'Contraseña temporal asignada. Compártela de forma segura con el colaborador.');
    }

    private function esUltimoCoordinador(Usuario $usuario): bool
    {
        return Usuario::activos()->conRol('coordinador')->where('id', '<>', $usuario->id)->doesntExist();
    }
}