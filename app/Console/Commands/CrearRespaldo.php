<?php

namespace App\Console\Commands;

use App\Services\Auditoria;
use App\Services\Sistema\Respaldos;
use Illuminate\Console\Command;

/** Respaldo completo (base de datos + archivos privados) y depuración según la retención. Programado a diario. */
class CrearRespaldo extends Command
{
    protected $signature = 'clinica:respaldo {--sin-depurar : No borrar respaldos antiguos}';

    protected $description = 'Crea un respaldo de la base de datos y de los archivos privados y depura los antiguos';

    public function handle(Respaldos $respaldos): int
    {
        try {
            $r = $respaldos->crear('programado');
        } catch (\Throwable $e) {
            Auditoria::registrar('crear_respaldo', 'sistema', 'Falló el respaldo programado: '.$e->getMessage(), null, null, null, null, null, null, 'fallo');
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $verificacion = $respaldos->verificar($r['nombre']);
        Auditoria::registrar('crear_respaldo', 'sistema', "Respaldo {$r['nombre']} creado (".($verificacion['correcto'] ? 'verificado' : 'con problemas').')', null, null,
            ['respaldo' => $r['nombre'], 'bytes' => $r['tamano']], null, null, null, $verificacion['correcto'] ? 'exito' : 'fallo');
        $this->info("Respaldo creado: {$r['nombre']} · ".($verificacion['correcto'] ? 'verificado' : 'CON PROBLEMAS: '.implode(' ', $verificacion['problemas'])));

        if (! $this->option('sin-depurar')) {
            $borrados = $respaldos->depurar();
            if ($borrados) {
                Auditoria::registrar('depurar_respaldos', 'sistema', 'Respaldos antiguos eliminados por retención: '.implode(', ', $borrados));
            }
            $this->line('Respaldos antiguos eliminados: '.(count($borrados) ?: 'ninguno'));
        }

        return $verificacion['correcto'] ? self::SUCCESS : self::FAILURE;
    }
}