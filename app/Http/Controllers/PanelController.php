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
 * Panel principal: muestra las secciones que corresponden a los permisos ACUMULADOS
 * del usuario, sin duplicar información entre roles.
 */
class PanelController extends Controller
{
    public function __invoke(Request $request, Agenda $agenda)
    {
        $yo = $request->user()->load('perfil', 'roles');
        $hoyInicio = now()->startOfDay();
        $hoyFin = now()->endOfDay();
        $s = [];

        // Supervisión (Coordinador)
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

        // Operación de agenda (Administrativo / Coordinador)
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
                // Citas cuyo horario terminó sin asistencia registrada (solo para quien puede registrarla en cualquier cita).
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

        // Mi práctica clínica (Titular / Terapeuta / Co-terapeuta, y Coordinador que atiende casos)
        if ($yo->tienePracticaClinica()) {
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
                // Solo asignaciones ACTIVAS propias (antes contaba todo lo visible: con ver_todos mostraba toda la clínica).
                'pacientes' => $yo->puedeSerResponsable() ? $yo->pacientesAsignadosActivos() : null,
                'sesiones_registradas' => BitacoraClinica::where('autor_id', $yo->id)->where('estado', 'registrada')->count(),
            ];
        }

        $s['notificaciones'] = Notificacion::where('usuario_id', $yo->id)->latest('created_at')->limit(5)->get();

        return view('panel.index', ['yo' => $yo, 's' => $s]);
    }

    /** Selector "Actuando como…": define el rol que queda registrado en la auditoría. */
    public function cambiarContexto(Request $request)
    {
        $clave = $request->validate(['rol' => ['required', 'string']])['rol'];
        $usuario = $request->user();
        abort_unless($usuario->tieneRol($clave), 403);
        $request->session()->put('rol_activo', $clave);
        Auditoria::registrar('cambiar_contexto', 'acceso', "Cambio de contexto a {$clave}", $usuario);

        return back()->with('exito', 'Ahora estás actuando como '.$usuario->roles->firstWhere('clave', $clave)->nombre.'.');
    }
}