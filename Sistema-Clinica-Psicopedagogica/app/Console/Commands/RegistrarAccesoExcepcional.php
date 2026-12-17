<?php

namespace App\Console\Commands;

use App\Services\Auditoria;
use App\Services\Notificador;
use Illuminate\Console\Command;


class RegistrarAccesoExcepcional extends Command
{
    protected $signature = 'clinica:registrar-acceso-excepcional
                            {--responsable= : Nombre de quien realizará la intervención}
                            {--motivo= : Motivo (incidente, solicitud de la coordinación…)}
                            {--alcance= : Qué tablas o archivos se consultarán o modificarán}';

    protected $description = 'Registra en la auditoría una intervención técnica excepcional en el servidor y avisa a la coordinación';

    public function handle(): int
    {
        $datos = [
            'responsable' => trim((string) ($this->option('responsable') ?: $this->ask('Responsable de la intervención'))),
            'motivo' => trim((string) ($this->option('motivo') ?: $this->ask('Motivo'))),
            'alcance' => trim((string) ($this->option('alcance') ?: $this->ask('Alcance (tablas, archivos, periodo)'))),
        ];
        foreach ($datos as $campo => $valor) {
            if (mb_strlen($valor) < 5) {
                $this->error("Escribe el dato «{$campo}» (al menos 5 caracteres).");

                return self::FAILURE;
            }
        }

        $m = Auditoria::registrar('acceso_excepcional', 'sistema', "Intervención técnica excepcional registrada por {$datos['responsable']}", null,
            null, ['alcance' => $datos['alcance']], $datos['motivo'], null, null);
        Notificador::aCoordinadores('sistema.acceso_excepcional', 'Intervención técnica excepcional',
            "El equipo técnico registró una intervención en el servidor. Responsable: {$datos['responsable']}. Motivo: {$datos['motivo']}. Alcance: {$datos['alcance']}.");

        $this->info("Intervención registrada en la auditoría (movimiento #{$m->id}) y notificada a la coordinación.");

        return self::SUCCESS;
    }
}