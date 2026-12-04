<?php

namespace App\Services\Sistema;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Verifica que los archivos privados (documentos del personal y evidencias de bitácora) sigan
 * existiendo y que su contenido coincida con el SHA-256 guardado al subirlos.
 * Solo informa tabla e id del registro: nunca nombres de archivo ni datos de personas.
 */
class Integridad
{
    public const TABLAS = ['documentos_personal' => 'Documentos del personal', 'evidencias_bitacora' => 'Evidencias de bitácora'];

    public function verificar(): array
    {
        $disco = Storage::disk('local');
        $resultado = [];
        foreach (self::TABLAS as $tabla => $titulo) {
            $r = ['titulo' => $titulo, 'revisados' => 0, 'correctos' => 0, 'faltantes' => [], 'alterados' => []];
            DB::table($tabla)->whereNull('deleted_at')->orderBy('id')->select('id', 'ruta', 'sha256')
                ->chunk(200, function ($filas) use (&$r, $disco) {
                    foreach ($filas as $f) {
                        $r['revisados']++;
                        if (! $disco->exists($f->ruta)) {
                            $r['faltantes'][] = $f->id;
                        } elseif (! hash_equals($f->sha256, hash_file('sha256', $disco->path($f->ruta)))) {
                            $r['alterados'][] = $f->id;
                        } else {
                            $r['correctos']++;
                        }
                    }
                });
            $resultado[$tabla] = $r;
        }

        return $resultado;
    }
}