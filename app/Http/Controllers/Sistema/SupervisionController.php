<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\AuditoriaMovimiento;
use App\Models\Permiso;
use App\Models\Rol;
use App\Services\Sistema\EstadoSistema;
use App\Services\Sistema\RegistroEventos;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Consultas técnicas de solo lectura: matriz de roles, auditoría técnica, eventos y estado. */
class SupervisionController extends Controller
{
    /**
     * Módulos cuya DESCRIPCIÓN puede contener datos de pacientes: en la consola técnica solo se muestran
     * metadatos (quién, cuándo, módulo, acción, resultado, tipo e id del registro).
     */
    public const MODULOS_CLINICOS = ['pacientes', 'citas', 'bitacora', 'cuestionario', 'evaluaciones', 'reportes', 'autorizaciones'];

    /** Matriz de solo lectura (decisión R4-A): los cambios se hacen en config/clinica.php + RolesPermisosSeeder. */
    public function roles()
    {
        return view('sistema.roles', [
            'roles' => Rol::with('permisos:id')->withCount('usuarios')->orderBy('prioridad')->get(),
            'permisos' => Permiso::orderBy('modulo')->orderBy('clave')->get()->groupBy('modulo'),
        ]);
    }

    public function auditoria(Request $request)
    {
        $f = $request->validate([
            'vista' => ['nullable', 'in:todo,root,fallos'], 'modulo' => ['nullable', 'string', 'max:40'],
            'desde' => ['nullable', 'date'], 'hasta' => ['nullable', 'date'],
        ]);
        $vista = $f['vista'] ?? 'todo';
        $movimientos = AuditoriaMovimiento::with('usuario.perfil', 'rol')
            ->when($vista === 'root', fn ($q) => $q->where('modulo', 'sistema'))
            ->when($vista === 'fallos', fn ($q) => $q->where('resultado', '<>', 'exito'))
            ->when($f['modulo'] ?? null, fn ($q, $m) => $q->where('modulo', $m))
            ->when($f['desde'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['hasta'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()))
            ->latest('created_at')->paginate(40)->withQueryString();

        return view('sistema.auditoria', [
            'movimientos' => $movimientos, 'vista' => $vista,
            'modulos' => AuditoriaMovimiento::select('modulo')->distinct()->orderBy('modulo')->pluck('modulo'),
            'clinicos' => self::MODULOS_CLINICOS,
        ]);
    }

    public function eventos(Request $request, RegistroEventos $eventos)
    {
        $nivel = $request->validate(['nivel' => ['nullable', 'in:emergency,alert,critical,error,warning,notice,info,debug']])['nivel'] ?? null;

        return view('sistema.eventos', [
            'entradas' => $eventos->entradas(150, $nivel), 'nivel' => $nivel,
            'fallidos' => $eventos->trabajosFallidos(), 'conteo' => $eventos->conteo24h(),
        ]);
    }

    public function estado(EstadoSistema $estado)
    {
        return view('sistema.estado', ['estado' => $estado->resumen()]);
    }
}