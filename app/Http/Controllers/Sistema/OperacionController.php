<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\Configuracion;
use App\Models\SolicitudAutorizacion;
use App\Services\Auditoria;
use App\Services\RegistroTemporal;
use App\Services\Sistema\Integridad;
use App\Services\Sistema\Respaldos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;


class OperacionController extends Controller
{
    public function respaldos(Respaldos $respaldos)
    {
        return view('sistema.respaldos', [
            'respaldos' => $respaldos->listar(),
            'retencion' => (int) Configuracion::valor('respaldos_retencion_dias', 30),
            'libre' => $respaldos->espacioLibre(),
        ]);
    }

    public function crearRespaldo(Respaldos $respaldos)
    {
        try {
            $r = $respaldos->crear('consola web');
            $v = $respaldos->verificar($r['nombre']);
        } catch (\Throwable $e) {
            report($e);
            Auditoria::registrar('crear_respaldo', 'sistema', 'Falló la creación del respaldo manual por un error técnico', null, null, null, null, null, null, 'fallo');

            return back()->with('error', 'No se pudo crear el respaldo: '.Str::limit($e->getMessage(), 200));
        }
        Auditoria::registrar('crear_respaldo', 'sistema', "Respaldo manual {$r['nombre']}", null, null, ['respaldo' => $r['nombre'], 'bytes' => $r['tamano']], null, null, null, $v['correcto'] ? 'exito' : 'fallo');

        return back()->with($v['correcto'] ? 'exito' : 'error', $v['correcto'] ? "Respaldo {$r['nombre']} creado y verificado." : 'El respaldo se creó pero no pasó la verificación: '.implode(' ', $v['problemas']));
    }

    public function verificarRespaldo(string $nombre, Respaldos $respaldos)
    {
        $v = $respaldos->verificar($nombre);
        Auditoria::registrar('verificar_respaldo', 'sistema', "Verificación del respaldo {$nombre}", null, null, ['respaldo' => $nombre], null, null, null, $v['correcto'] ? 'exito' : 'fallo');

        return back()->with($v['correcto'] ? 'exito' : 'error', $v['correcto'] ? "El respaldo {$nombre} está íntegro." : implode(' ', $v['problemas']));
    }

    public function configuracion()
    {
        $valores = Configuracion::where('ambito', 'sistema')->pluck('valor', 'clave');

        return view('sistema.configuracion', [
            'valores' => collect(config('clinica.configuraciones_sistema'))->map(fn ($def, $clave) => $valores[$clave] ?? $def[0]),
        ]);
    }

    public function guardarConfiguracion(Request $request)
    {
        $d = $request->validate([
            'registro_publico_activo' => ['required', 'boolean'],
            'aviso_global' => ['nullable', 'string', 'max:300'],
            'respaldos_retencion_dias' => ['required', 'integer', 'between:1,365'],
            'root_inactividad_minutos' => ['required', 'integer', 'between:5,60'],
        ]);
        $d['registro_publico_activo'] = (bool) $d['registro_publico_activo'];
        $aviso = trim((string) ($d['aviso_global'] ?? ''));
        if ($aviso !== '') {
            $aviso = mb_strtoupper(mb_substr($aviso, 0, 1, 'UTF-8'), 'UTF-8').mb_strtolower(mb_substr($aviso, 1, null, 'UTF-8'), 'UTF-8');
        }
        $d['aviso_global'] = $aviso;
        foreach ($d as $clave => $valor) {
            $conf = Configuracion::firstOrNew(['clave' => $clave]);
            $antes = $conf->valor;
            if ($antes !== $valor) {
                $conf->fill(['valor' => $valor, 'ambito' => 'sistema', 'descripcion' => config("clinica.configuraciones_sistema.{$clave}.1"), 'actualizado_por' => $request->user()->id])->save();
                Auditoria::registrar('actualizar_configuracion', 'sistema', "Configuración global «{$clave}» actualizada", $conf, ['clave' => $clave, 'valor' => $antes], ['clave' => $clave, 'valor' => $valor]);
            }
        }

        return back()->with('exito', 'Configuración global guardada.');
    }

    public function mantenimiento(Request $request)
    {
        return view('sistema.mantenimiento', [
            'enMantenimiento' => app()->isDownForMaintenance(),
            'integridad' => $request->session()->get('sistema.integridad'),
            'sesionesVencidas' => DB::table('sessions')->where('last_activity', '<', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())->count(),
            'autorizacionesVencidas' => SolicitudAutorizacion::whereIn('estado', ['pendiente', 'aprobada'])->where('expira_en', '<', now())->count(),
        ]);
    }

    public function ejecutar(Request $request, string $tarea, Integridad $integridad, RegistroTemporal $temporal)
    {
        $respuesta = back();
        $mensaje = match ($tarea) {
            'limpiar-caches' => (function () {
                Artisan::call('optimize:clear');

                return 'Cachés de configuración, rutas, vistas y eventos limpiadas.';
            })(),
            'sesiones' => 'Sesiones vencidas eliminadas: '.DB::table('sessions')->where('last_activity', '<', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())->delete().'.',
            'temporales' => 'Carpetas temporales del registro eliminadas: '.$temporal->purgarAbandonados().'.',
            'autorizaciones' => 'Solicitudes de autorización marcadas como expiradas: '.SolicitudAutorizacion::whereIn('estado', ['pendiente', 'aprobada'])->where('expira_en', '<', now())->update(['estado' => 'expirada', 'updated_at' => now()]).'.',
            'integridad' => (function () use ($integridad, $request) {
                $r = $integridad->verificar();
                $request->session()->flash('sistema.integridad', $r);
                $problemas = collect($r)->sum(fn ($t) => count($t['faltantes']) + count($t['alterados']));

                return $problemas ? "Verificación terminada: {$problemas} archivo(s) con problemas." : 'Verificación terminada: todos los archivos coinciden con su SHA-256.';
            })(),
            'mantenimiento-activar' => (function () use (&$respuesta) {
                // Root conserva el acceso con la cookie de paso que genera la URL secreta.
                $secreto = Str::random(40);
                Artisan::call('down', ['--secret' => $secreto, '--retry' => 60]);
                $respuesta = redirect('/'.$secreto);

                return 'Modo mantenimiento activado. Tu navegador conserva el acceso; vuelve a /sistema.';
            })(),
            'mantenimiento-desactivar' => (function () {
                Artisan::call('up');

                return 'Modo mantenimiento desactivado: el sistema está disponible.';
            })(),
            default => abort(404),
        };
        Auditoria::registrar('mantenimiento', 'sistema', "Tarea de mantenimiento «{$tarea}»: {$mensaje}");

        return $respuesta->with('exito', $mensaje);
    }
}