<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaMovimiento;
use App\Models\Usuario;
use App\Support\EtiquetasAuditoria;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Bitácora de auditoría: quién realizó qué acción, con qué rol, sobre qué registro y cuándo.
 * Dos vistas: «Movimientos» (operación del sistema) y «Accesos» (inicios y cierres de sesión,
 * cambios de contraseña y de rol en uso). Solo lectura.
 */
class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'vista' => ['nullable', 'in:movimientos,accesos'],
            'usuario' => ['nullable', 'integer'], 'modulo' => ['nullable', 'string', 'max:40'], 'accion' => ['nullable', 'string', 'max:40'],
            'desde' => ['nullable', 'date'], 'hasta' => ['nullable', 'date'], 'q' => ['nullable', 'string', 'max:100'], 'criticas' => ['nullable', 'boolean'],
        ]);
        $accesos = ($f['vista'] ?? 'movimientos') === 'accesos';
        $acceso = EtiquetasAuditoria::MODULO_ACCESOS;

        $movimientos = AuditoriaMovimiento::with('usuario.perfil', 'rol')
            ->when($accesos, fn ($q) => $q->where('modulo', $acceso), fn ($q) => $q->where('modulo', '<>', $acceso))
            ->when($f['usuario'] ?? null, fn ($q, $v) => $q->where('usuario_id', $v))
            ->when(! $accesos ? ($f['modulo'] ?? null) : null, fn ($q, $v) => $q->where('modulo', $v))
            ->when($f['accion'] ?? null, fn ($q, $v) => $q->where('accion', $v))
            ->when($f['desde'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['hasta'] ?? null, fn ($q, $v) => $q->where('created_at', '<', Carbon::parse($v)->addDay()))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where('descripcion', 'ilike', "%{$v}%"))
            ->when(! $accesos && ($f['criticas'] ?? false), fn ($q) => $q->whereNotNull('solicitud_autorizacion_id'))
            ->latest('created_at')->paginate(30)->withQueryString();

        $base = AuditoriaMovimiento::query()->when($accesos, fn ($q) => $q->where('modulo', $acceso), fn ($q) => $q->where('modulo', '<>', $acceso));

        return view('auditoria.index', [
            'accesos' => $accesos,
            'movimientos' => $movimientos,
            'usuarios' => Usuario::with('perfil')->whereIn('id', (clone $base)->select('usuario_id')->distinct())->get()->sortBy('nombre_completo'),
            'modulos' => $accesos ? collect() : (clone $base)->select('modulo')->distinct()->orderBy('modulo')->pluck('modulo'),
            'acciones' => (clone $base)->select('accion')->distinct()->orderBy('accion')->pluck('accion'),
        ]);
    }
}