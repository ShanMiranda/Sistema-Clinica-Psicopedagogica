<?php

namespace App\Console\Commands;

use App\Services\Sistema\Respaldos;
use Illuminate\Console\Command;

class VerificarRespaldo extends Command
{
    protected $signature = 'clinica:respaldo-verificar {nombre? : AAAAMMDD-HHMMSS (por omisión, el más reciente)}';

    protected $description = 'Verifica los hash SHA-256 y la lectura de un respaldo';

    public function handle(Respaldos $respaldos): int
    {
        $nombre = $this->argument('nombre') ?? ($respaldos->listar()[0]['nombre'] ?? null);
        if (! $nombre) {
            $this->error('No hay respaldos.');

            return self::FAILURE;
        }
        $r = $respaldos->verificar($nombre);
        $r['correcto'] ? $this->info("Respaldo {$nombre}: correcto.") : $this->error("Respaldo {$nombre}: ".implode(' ', $r['problemas']));

        return $r['correcto'] ? self::SUCCESS : self::FAILURE;
    }
}