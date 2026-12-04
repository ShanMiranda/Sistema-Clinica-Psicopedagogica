<?php

namespace App\Services\Sistema;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Lectura de errores y eventos para la consola técnica, SIN contexto: nivel, fecha, mensaje
 * (recortado y sin la consulta SQL, que podría contener datos de pacientes) y archivo:línea.
 */
class RegistroEventos
{
    /** Últimas entradas de storage/logs/laravel.log (lee solo el final del archivo). */
    public function entradas(int $limite = 100, ?string $nivel = null): array
    {
        $ruta = storage_path('logs/laravel.log');
        if (! is_file($ruta)) {
            return [];
        }
        $texto = $this->final($ruta, 2 * 1024 * 1024);
        preg_match_all('/^\[(\d{4}-\d{2}-\d{2}[ T][\d:.+\-]+)\] \w+\.(\w+): (.*?)(?=^\[\d{4}-\d{2}-\d{2}[ T]|\z)/ms', $texto, $m, PREG_SET_ORDER);
        $entradas = [];
        foreach (array_reverse($m) as $e) {
            $nivelEntrada = strtolower($e[2]);
            if ($nivel && $nivelEntrada !== $nivel) {
                continue;
            }
            $entradas[] = ['fecha' => $e[1], 'nivel' => $nivelEntrada] + $this->depurar($e[3]);
            if (count($entradas) >= $limite) {
                break;
            }
        }

        return $entradas;
    }

    /** Conteo por nivel en las últimas 24 horas (para las alertas del panel). */
    public function conteo24h(): array
    {
        $desde = now()->subDay();

        return collect($this->entradas(1000))
            ->filter(fn ($e) => rescue(fn () => Carbon::parse($e['fecha'])->gte($desde), false, false))
            ->countBy('nivel')->all();
    }

    /** Trabajos fallidos de la cola: sin carga útil (payload). */
    public function trabajosFallidos(int $limite = 50): array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return [];
        }

        return DB::table('failed_jobs')->latest('failed_at')->limit($limite)->get(['id', 'uuid', 'queue', 'failed_at', 'exception'])
            ->map(fn ($j) => ['id' => $j->id, 'cola' => $j->queue, 'fecha' => $j->failed_at] + $this->depurar((string) $j->exception))->all();
    }

    /** Mensaje de una línea, sin SQL ni contexto, y ubicación archivo:línea si existe. */
    private function depurar(string $cuerpo): array
    {
        $primera = trim(Str::before($cuerpo, "\n"));
        $ubicacion = null;
        if (preg_match('/ at (\/\S+?):(\d+)\)?/', $cuerpo, $u) || preg_match('/in (\/\S+?):(\d+)/', $cuerpo, $u)) {
            $ubicacion = str_replace(base_path().'/', '', $u[1]).':'.$u[2];
        }
        // Quita el contexto JSON, la consulta SQL y los valores entre comillas.
        $mensaje = preg_replace('/\s*\{.*$/s', '', $primera);
        $mensaje = preg_replace('/\(Connection: .*$/s', '', $mensaje);
        $mensaje = preg_replace('/(SQL|DETAIL|CONTEXT):.*$/s', '', $mensaje);
        $mensaje = preg_replace('/"[^"]*"|\'[^\']*\'/', '«…»', $mensaje);

        return ['mensaje' => Str::limit(trim($mensaje), 240), 'ubicacion' => $ubicacion];
    }

    private function final(string $ruta, int $bytes): string
    {
        $tamano = filesize($ruta);
        $f = fopen($ruta, 'r');
        if ($tamano > $bytes) {
            fseek($f, -$bytes, SEEK_END);
        }
        $texto = stream_get_contents($f);
        fclose($f);

        return $texto;
    }
}