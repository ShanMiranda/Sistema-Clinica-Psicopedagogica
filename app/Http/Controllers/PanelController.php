<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaMovimiento;
use App\Models\BitacoraClinica;
use App\Models\Cita;
use App\Models\Notificacion;
use App\Models\Paciente;
use App\Models\SolicitudAutorizacion;
use App\Models\SolicitudRegistro;
use App\Models\Usuario;
use App\Services\Agenda;
use App\Services\Auditoria;
use Illuminate\Http\Request;

/**
 * Panel principal: muestra las secciones que corresponden a los permisos del usuario
 */
class PanelController extends Controller
{
    public function __invoke(Request $request, Agenda $agenda)
    {
        $yo = $request->user()->load('perfil', 'roles');
        $roles = $yo->roles->reject(fn ($rol) => in_array($rol->clave, config('clinica.roles_tecnicos'), true))
            ->sortBy('prioridad')->values();
        $rolActivoOriginal = $request->session()->get('rol_activo');
        $hoyInicio = now()->startOfDay();
        $hoyFin = now()->endOfDay();
        $resumenesRoles = [];

        try {
            foreach ($roles as $rol) {
                $request->session()->put('rol_activo', $rol->clave);
                $yo->refrescarPermisos();
                $datos = $this->resumenPorRol($yo, $agenda, $hoyInicio, $hoyFin);
                $resumenesRoles[$rol->clave] = [
                    'rol' => $rol,
                    'datos' => $datos,
                    'metricas' => $this->metricasResumen($datos),
                ];
            }
        } finally {
            if ($rolActivoOriginal === null) {
                $request->session()->forget('rol_activo');
            } else {
                $request->session()->put('rol_activo', $rolActivoOriginal);
            }
            $yo->refrescarPermisos();
        }

        $rolActivoClave = isset($resumenesRoles[$rolActivoOriginal])
            ? $rolActivoOriginal
            : ($roles->first()?->clave);
        $s = $resumenesRoles[$rolActivoClave]['datos'] ?? [];
        $s['notificaciones'] = Notificacion::where('usuario_id', $yo->id)->latest('created_at')->limit(5)->get();

        return view('panel.index', [
            'yo' => $yo,
            's' => $s,
            'resumenesRoles' => $resumenesRoles,
            'rolActivoClave' => $rolActivoClave,
        ]);
    }

    private function resumenPorRol(Usuario $yo, Agenda $agenda, $hoyInicio, $hoyFin): array
    {
        $s = [];

        if ($yo->tienePermiso('personal.ver')) {
            $s['supervision'] = [
                'terapeutas_activos' => Usuario::activos()->conRol('titular', 'terapeuta', 'co_terapeuta')->count(),
                'pacientes' => Paciente::count(),
                'solicitudes' => SolicitudRegistro::where('estado', 'pendiente')->count(),
                'autorizaciones' => SolicitudAutorizacion::where('estado', 'pendiente')->count(),
            ];
        }
        if ($yo->tienePermiso('auditoria.ver')) {
            $s['actividad'] = AuditoriaMovimiento::with('usuario.perfil', 'rol')
                ->where('modulo', '<>', 'acceso')->latest('created_at')->limit(8)->get();
        }

        if ($yo->tienePermiso('calendario.general') && $yo->tieneAlgunPermiso('citas.agendar', 'citas.asistencia')) {
            $citasHoy = Cita::with('paciente', 'participantes.usuario.perfil', 'asistencia', 'area')
                ->whereBetween('inicia_en', [$hoyInicio, $hoyFin])->whereNotIn('estado', ['reagendada'])->orderBy('inicia_en')->get();
            $s['agenda'] = [
                'citas_hoy' => $citasHoy,
                'pendientes' => $citasHoy->where('estado', 'programada')->count(),
                'completadas' => $citasHoy->where('estado', 'completada')->count(),
                'inasistencias' => $citasHoy->where('estado', 'inasistencia')->count(),
                'proximas' => Cita::with('paciente', 'participantes.usuario.perfil')->where('estado', 'programada')
                    ->where('inicia_en', '>', $hoyFin)->orderBy('inicia_en')->limit(6)->get(),
                'sin_asistencia' => $yo->tienePermiso('citas.asistencia')
                    ? Cita::with('paciente', 'participantes.usuario.perfil')->asistenciaSinRegistrar()->orderBy('inicia_en')->get()
                    : null,
            ];
            if ($yo->tienePermiso('citas.disponibilidad')) {
                $ahora = now();
                $ocupados = $agenda->ocupados($ahora, $ahora->copy()->addMinutes(1));
                $s['disponibilidad'] = $agenda->especialistas()->map(fn ($u) => ['usuario' => $u, 'ocupado' => $ocupados->has($u->id)]);
            }
        }

        $rol = $yo->rolActivo();
        $tieneRolClinicoSeparado = $yo->roles->contains('es_clinico', true);
        if ($yo->tienePracticaClinica() && ($rol?->es_clinico || ($rol?->clave === 'coordinador' && ! $tieneRolClinicoSeparado))) {
            $mias = Cita::with('paciente', 'participantes.usuario.perfil', 'area', 'bitacora')->deUsuario($yo->id);
            $s['clinico'] = [
                'hoy' => (clone $mias)->whereBetween('inicia_en', [$hoyInicio, $hoyFin])->whereNotIn('estado', ['cancelada', 'reagendada'])->orderBy('inicia_en')->get(),
                'proximas' => (clone $mias)->where('estado', 'programada')->where('inicia_en', '>', $hoyFin)->orderBy('inicia_en')->limit(6)->get(),
                'sin_asistencia' => Cita::asistenciaSinRegistrar()
                    ->whereHas('participantes', fn ($p) => $p->where('usuario_id', $yo->id)->where('papel', 'responsable'))->count(),
                'pendientes_bitacora' => $yo->tienePermiso('bitacora.registrar')
                    ? Cita::with('paciente', 'bitacora')
                        ->whereHas('participantes', fn ($p) => $p->where('usuario_id', $yo->id)->where('papel', 'responsable'))
                        ->whereIn('estado', ['en_curso', 'programada'])->where('inicia_en', '<', now())
                        ->whereDoesntHave('bitacora', fn ($b) => $b->where('estado', 'registrada'))
                        ->orderBy('inicia_en')->get()
                    : collect(),
                'pacientes' => $yo->puedeSerResponsable() ? $yo->pacientesAsignadosActivos() : null,
                'sesiones_registradas' => BitacoraClinica::where('autor_id', $yo->id)->where('estado', 'registrada')->count(),
            ];
        }

        return $s;
    }

    private function metricasResumen(array $s): array
    {
        $metricas = [];
        if (isset($s['supervision'])) {
            $metricas[] = ['rotulo' => 'Especialistas activos', 'valor' => $s['supervision']['terapeutas_activos']];
            $metricas[] = ['rotulo' => 'Pacientes registrados', 'valor' => $s['supervision']['pacientes']];
            $metricas[] = ['rotulo' => 'Solicitudes pendientes', 'valor' => $s['supervision']['solicitudes'], 'tono' => $s['supervision']['solicitudes'] ? 'aviso' : null];
            $metricas[] = ['rotulo' => 'Autorizaciones pendientes', 'valor' => $s['supervision']['autorizaciones'], 'tono' => $s['supervision']['autorizaciones'] ? 'aviso' : null];
        }
        if (isset($s['agenda'])) {
            $metricas[] = ['rotulo' => 'Citas de hoy', 'valor' => $s['agenda']['citas_hoy']->count()];
            $metricas[] = ['rotulo' => 'Pendientes de hoy', 'valor' => $s['agenda']['pendientes']];
            $metricas[] = ['rotulo' => 'Atendidas hoy', 'valor' => $s['agenda']['completadas']];
            $metricas[] = ['rotulo' => 'Inasistencias hoy', 'valor' => $s['agenda']['inasistencias']];
        }
        if (isset($s['clinico'])) {
            $metricas[] = ['rotulo' => 'Mis citas de hoy', 'valor' => $s['clinico']['hoy']->count()];
            if (! is_null($s['clinico']['pacientes'])) {
                $metricas[] = ['rotulo' => 'Mis pacientes asignados', 'valor' => $s['clinico']['pacientes']];
            }
            if (isset($s['clinico']['pendientes_bitacora'])) {
                $metricas[] = ['rotulo' => 'Bitácoras pendientes', 'valor' => $s['clinico']['pendientes_bitacora']->count()];
            }
            $metricas[] = ['rotulo' => 'Sesiones registradas', 'valor' => $s['clinico']['sesiones_registradas']];
        }

        return $metricas;
    }

    /** Selector "Actuando como…": define el rol que queda registrado en la auditoría. */
    public function cambiarContexto(Request $request)
    {
        $clave = $request->validate(['rol' => ['required', 'string']])['rol'];
        $usuario = $request->user();
        abort_unless($usuario->tieneRol($clave), 403);
        $request->session()->put('rol_activo', $clave);
        Auditoria::registrar('cambiar_contexto', 'acceso', "Cambio de contexto a {$clave}", $usuario);

        return redirect()->route('panel')->with('exito', 'Ahora estás actuando como '.$usuario->roles->firstWhere('clave', $clave)->nombre.'.');
    }
}