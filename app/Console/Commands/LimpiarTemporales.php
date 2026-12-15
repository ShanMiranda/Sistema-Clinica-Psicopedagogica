<?php

namespace App\Console\Commands;

use App\Services\RegistroTemporal;
use Illuminate\Console\Command;

/** Borra los PDF temporales de registros abandonados (más de 2 horas). Se programa cada hora en routes/console.php. */
class LimpiarTemporales extends Command
{
    protected $signature = 'clinica:limpiar-temporales';

    protected $description = 'Borra los archivos temporales del registro público con más de '.RegistroTemporal::HORAS_VIGENCIA.' horas';

    public function handle(RegistroTemporal $temporal): int
    {
        $borradas = $temporal->purgarAbandonados();
        $this->info("Carpetas temporales borradas: {$borradas}.");

        return self::SUCCESS;
    }
}