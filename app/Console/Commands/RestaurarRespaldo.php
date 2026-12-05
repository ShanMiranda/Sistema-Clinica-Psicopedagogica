<?php

namespace App\Console\Commands;

use App\Services\Auditoria;
use App\Services\Sistema\Respaldos;
use Illuminate\Console\Command;

/**
 * Restauración: SOLO desde la consola del servidor (la web no la ofrece). Es destructiva: reemplaza la
 * base de datos y los archivos privados por los del respaldo. Pide escribir el nombre de la base para confirmar.
 * Recomendación: activar el modo mantenimiento antes (php artisan down) y crear un respaldo del estado actual.
 */
class RestaurarRespaldo extends Command
{
    protected $signature = 'clinica:respaldo-restaurar {nombre : AAAAMMDD-HHMMSS} {--justificacion=}';

    protected $description = 'Restaura un respaldo (base de datos y archivos privados). Destructivo.';

    public function handle(Respaldos $respaldos): int
    {
        $nombre = $this->argument('nombre');
        $info = $respaldos->describir($nombre);
        if (! $info) {
            $this->error('El respaldo no existe.');

            return self::FAILURE;
        }
        $base = config('database.connections.'.config('database.default').'.database');
        $this->warn("Se REEMPLAZARÁ la base «{$base}» y los archivos privados por el respaldo {$nombre} ({$info['creado_en']}).");
        $justificacion = trim((string) ($this->option('justificacion') ?: $this->ask('Justificación')));
        if (mb_strlen($justificacion) < 10) {
            $this->error('La justificación debe tener al menos 10 caracteres.');

            return self::FAILURE;
        }
        if ($this->ask("Para confirmar, escribe el nombre de la base de datos ({$base})") !== $base) {
            $this->error('Confirmación incorrecta. No se restauró nada.');

            return self::FAILURE;
        }

        try {
            $respaldos->restaurar($nombre);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        // Se registra DESPUÉS de restaurar (la restauración reemplaza también la tabla de auditoría).
        Auditoria::registrar('restaurar_respaldo', 'sistema', "Base de datos y archivos restaurados desde el respaldo {$nombre}", null, null, ['respaldo' => $nombre], $justificacion);
        $this->info('Restauración terminada. Ejecuta «php artisan migrate --force» si el respaldo es de una versión anterior y «php artisan optimize:clear».');

        return self::SUCCESS;
    }
}