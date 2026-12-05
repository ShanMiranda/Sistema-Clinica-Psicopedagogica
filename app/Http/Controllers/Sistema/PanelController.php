<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\AuditoriaMovimiento;
use App\Models\Usuario;
use App\Services\Sistema\EstadoSistema;
use App\Services\Sistema\RegistroEventos;
use App\Services\Sistema\Respaldos;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Panel técnico: alertas y cifras de operación. Sin datos clínicos. */
class PanelController extends Controller
{
    public function index(EstadoSistema $estado, RegistroEventos $eventos, Respaldos $respaldos)
    {
        $alertas = [];
        if (config('app.debug') && app()->isProduction()) {
            $alertas[] = ['peligro', 'APP_DEBUG está activado en producción: los errores muestran detalles internos. Cámbialo a false en .env.'];
        }
        $pendientes = $estado->migracionesPendientes();
        if ($pendientes) {
            $alertas[] = ['peligro', "Hay {$pendientes} migración(es) pendiente(s). Ejecuta «php artisan migrate --force» en el servidor."];
        }
        $ultimo = $respaldos->listar()[0] ?? null;
        if (! $ultimo) {
            $alertas[] = ['aviso', 'Aún no existe ningún respaldo.'];
        } else {
            if (Carbon::parse($ultimo['creado_en'])->lt(now()->subHours(26))) {
                $alertas[] = ['aviso', 'El último respaldo tiene más de 26 horas. Revisa que el programador de tareas (cron) esté activo.'];
            }
            if (($ultimo['verificacion']['correcto'] ?? true) === false) {
                $alertas[] = ['peligro', "El respaldo {$ultimo['nombre']} no pasó la verificación."];
            }
        }
        $libre = $estado->espacioLibreBytes();
        if ($libre !== null && $libre < 2 * 1024 ** 3) {
            $alertas[] = ['aviso', 'Queda poco espacio en el disco del servidor: '.$estado->legible($libre).'.'];
        }
        $errores = $eventos->conteo24h();
        $graves = ($errores['error'] ?? 0) + ($errores['critical'] ?? 0) + ($errores['emergency'] ?? 0) + ($errores['alert'] ?? 0);
        if ($graves) {
            $alertas[] = ['aviso', "{$graves} error(es) registrados en las últimas 24 horas."];
        }
        $fallidos = count($eventos->trabajosFallidos(1000));
        if ($fallidos) {
            $alertas[] = ['aviso', "{$fallidos} trabajo(s) de la cola fallaron."];
        }
        $intentos = AuditoriaMovimiento::where('accion', 'login_fallido')->where('created_at', '>=', now()->subDay())->count();
        if ($intentos) {
            $alertas[] = ['aviso', "{$intentos} intento(s) fallidos de acceso a la cuenta Root en las últimas 24 horas."];
        }
        if (app()->isDownForMaintenance()) {
            $alertas[] = ['info', 'El sistema está en modo mantenimiento: el personal no puede usarlo.'];
        }
        $sinSegundoFactor = Usuario::activos()->conRol('coordinador')->whereNull('dos_factores_activado_en')->count();
        if ($sinSegundoFactor) {
            $alertas[] = ['info', "{$sinSegundoFactor} coordinador(es) sin segundo factor (es opcional y se activa en «Mi perfil»)."];
        }

        return view('sistema.panel', [
            'alertas' => $alertas,
            'cifras' => [
                'Cuentas activas' => Usuario::deLaClinica()->activos()->count(),
                'Coordinadores activos' => Usuario::activos()->conRol('coordinador')->count(),
                'Solicitudes de registro pendientes' => Usuario::deLaClinica()->where('estado', 'pendiente')->count(),
                'Sesiones abiertas' => DB::table('sessions')->whereNotNull('user_id')->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())->count(),
            ],
            'ultimoRespaldo' => $ultimo,
            'recientes' => AuditoriaMovimiento::where('modulo', 'sistema')->latest('created_at')->limit(8)->get(),
        ]);
    }
}