<?php

namespace App\Services\Sistema;

use App\Models\Configuracion;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Respaldos de la base de datos (pg_dump, formato personalizado) y de los archivos privados
 * (storage/app/private: documentos del personal y evidencias clínicas), con manifiesto SHA-256.
 *
 *  - Se guardan en storage/app/respaldos/AAAAMMDD-HHMMSS/ (fuera de public/; no se descargan por web, R5-A).
 *  - verificar(): recalcula los hash y comprueba que pg_restore pueda leer el volcado.
 *  - depurar(): elimina los respaldos más antiguos que la retención configurada (conserva siempre el último).
 *  - restaurar(): SOLO desde la consola del servidor (clinica:respaldo-restaurar).
 *
 * Las credenciales de la base se pasan a pg_dump por variables de entorno del proceso, nunca en la línea de órdenes.
 */
class Respaldos
{
    public const CARPETA = 'respaldos';

    public function raiz(): string
    {
        return config('clinica.respaldos_ruta') ?: storage_path('app/'.self::CARPETA);
    }

    /** Lista de respaldos, del más reciente al más antiguo. */
    public function listar(): array
    {
        if (! is_dir($this->raiz())) {
            return [];
        }

        return collect(File::directories($this->raiz()))
            ->map(fn ($dir) => $this->describir(basename($dir)))
            ->filter()
            ->sortByDesc('nombre')->values()->all();
    }

    public function describir(string $nombre): ?array
    {
        $dir = $this->ruta($nombre);
        $manifiesto = $dir.'/manifiesto.json';
        if (! is_file($manifiesto)) {
            return null;
        }
        $m = json_decode(file_get_contents($manifiesto), true) ?: [];

        return [
            'nombre' => $nombre,
            'creado_en' => $m['creado_en'] ?? null,
            'origen' => $m['origen'] ?? '—',
            'tamano' => collect($m['archivos'] ?? [])->sum('bytes'),
            'archivos' => $m['archivos'] ?? [],
            'verificado_en' => $m['verificado_en'] ?? null,
            'verificacion' => $m['verificacion'] ?? null,
        ];
    }

    /** Crea un respaldo completo y devuelve su descripción. */
    public function crear(string $origen = 'consola'): array
    {
        $nombre = now()->format('Ymd-His');
        $dir = $this->ruta($nombre, crear: true);
        $db = config('database.connections.'.config('database.default'));
        if (($db['driver'] ?? '') !== 'pgsql') {
            throw new RuntimeException('Los respaldos automáticos requieren PostgreSQL.');
        }

        try {
            $this->ejecutar(['pg_dump', '--format=custom', '--no-owner', '--no-privileges',
                '--host='.$db['host'], '--port='.$db['port'], '--username='.$db['username'],
                '--file='.$dir.'/base.dump', $db['database']], $this->entornoPg($db), 600);

            $privado = storage_path('app/private');
            File::ensureDirectoryExists($privado);
            $this->ejecutar(['tar', '--create', '--gzip', '--file='.$dir.'/archivos.tar.gz', '--directory='.$privado, '.'], [], 600);

            $manifiesto = [
                'nombre' => $nombre,
                'creado_en' => now()->toIso8601String(),
                'origen' => $origen,
                'aplicacion' => config('app.name'),
                'base_de_datos' => $db['database'],
                'archivos' => collect(['base.dump', 'archivos.tar.gz'])->map(fn ($a) => [
                    'archivo' => $a, 'bytes' => filesize($dir.'/'.$a), 'sha256' => hash_file('sha256', $dir.'/'.$a),
                ])->all(),
            ];
            file_put_contents($dir.'/manifiesto.json', json_encode($manifiesto, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            File::deleteDirectory($dir);
            throw $e;
        }

        return $this->describir($nombre);
    }

    /** Recalcula hash y prueba la lectura del volcado y del paquete de archivos. */
    public function verificar(string $nombre): array
    {
        $dir = $this->ruta($nombre);
        $info = $this->describir($nombre) ?? throw new RuntimeException('El respaldo no existe o no tiene manifiesto.');
        $problemas = [];
        foreach ($info['archivos'] as $a) {
            $ruta = $dir.'/'.$a['archivo'];
            if (! is_file($ruta)) {
                $problemas[] = "Falta {$a['archivo']}.";
            } elseif (! hash_equals($a['sha256'], hash_file('sha256', $ruta))) {
                $problemas[] = "{$a['archivo']} no coincide con su hash SHA-256 (archivo alterado o dañado).";
            }
        }
        if (! $problemas) {
            try {
                $this->ejecutar(['pg_restore', '--list', $dir.'/base.dump'], [], 120);
                $this->ejecutar(['tar', '--list', '--gzip', '--file='.$dir.'/archivos.tar.gz'], [], 120);
            } catch (\Throwable $e) {
                $problemas[] = 'No se pudo leer el respaldo: '.Str::limit($e->getMessage(), 200);
            }
        }
        $resultado = ['correcto' => ! $problemas, 'problemas' => $problemas];
        $m = json_decode(file_get_contents($dir.'/manifiesto.json'), true);
        $m['verificado_en'] = now()->toIso8601String();
        $m['verificacion'] = $resultado;
        file_put_contents($dir.'/manifiesto.json', json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $resultado;
    }

    /** Borra respaldos anteriores a la retención (días). Siempre conserva el más reciente. Devuelve los borrados. */
    public function depurar(?int $dias = null): array
    {
        $dias ??= max(1, (int) Configuracion::valor('respaldos_retencion_dias', 30));
        $limite = now()->subDays($dias);
        $borrados = [];
        foreach (array_slice($this->listar(), 1) as $r) {
            if ($r['creado_en'] && Carbon::parse($r['creado_en'])->lt($limite)) {
                File::deleteDirectory($this->ruta($r['nombre']));
                $borrados[] = $r['nombre'];
            }
        }

        return $borrados;
    }

    /**
     * Restaura base y archivos. Destructivo: reemplaza el contenido actual. Solo se invoca desde la consola
     * del servidor (comando clinica:respaldo-restaurar), nunca desde la web.
     */
    public function restaurar(string $nombre): void
    {
        $verificacion = $this->verificar($nombre);
        if (! $verificacion['correcto']) {
            throw new RuntimeException('El respaldo no pasó la verificación: '.implode(' ', $verificacion['problemas']));
        }
        $dir = $this->ruta($nombre);
        $db = config('database.connections.'.config('database.default'));
        // Las extensiones (citext, btree_gist, pg_trgm) pertenecen al superusuario: se excluyen de la lista de
        // restauración y deben existir ya en la base de destino (se crean en la instalación).
        $lista = collect(explode("\n", $this->ejecutar(['pg_restore', '--list', $dir.'/base.dump'], [], 120)))
            ->reject(fn ($linea) => preg_match('/\b(EXTENSION)\b/', $linea))->implode("\n");
        $archivoLista = tempnam(sys_get_temp_dir(), 'restaurar');
        file_put_contents($archivoLista, $lista);
        try {
            $this->ejecutar(['pg_restore', '--clean', '--if-exists', '--no-owner', '--no-privileges', '--single-transaction',
                '--use-list='.$archivoLista, '--host='.$db['host'], '--port='.$db['port'], '--username='.$db['username'],
                '--dbname='.$db['database'], $dir.'/base.dump'], $this->entornoPg($db), 900);
        } finally {
            @unlink($archivoLista);
        }

        $privado = storage_path('app/private');
        File::ensureDirectoryExists($privado);
        $this->ejecutar(['tar', '--extract', '--gzip', '--file='.$dir.'/archivos.tar.gz', '--directory='.$privado], [], 900);
    }

    public function espacioLibre(): ?int
    {
        $libre = @disk_free_space(storage_path());

        return $libre === false ? null : (int) $libre;
    }

    // ------------------------------------------------------------------ Internos

    /** Ruta segura: el nombre solo puede ser AAAAMMDD-HHMMSS (evita recorridos de directorio). */
    private function ruta(string $nombre, bool $crear = false): string
    {
        if (! preg_match('/^\d{8}-\d{6}$/', $nombre)) {
            throw new RuntimeException('Nombre de respaldo no válido.');
        }
        $dir = $this->raiz().'/'.$nombre;
        if ($crear) {
            if (is_dir($dir)) {
                throw new RuntimeException('Ya existe un respaldo con esa fecha y hora; espera un segundo e inténtalo de nuevo.');
            }
            File::ensureDirectoryExists($dir, 0700);
        }

        return $dir;
    }

    private function entornoPg(array $db): array
    {
        return ['PGPASSWORD' => (string) ($db['password'] ?? ''), 'PGCONNECT_TIMEOUT' => '10'];
    }

    private function ejecutar(array $comando, array $entorno, int $segundos): string
    {
        $proceso = new Process($comando, base_path(), $entorno + ['LC_ALL' => 'C'], null, $segundos);
        $proceso->run();
        if (! $proceso->isSuccessful()) {
            // El mensaje de error no incluye el entorno (la contraseña nunca se muestra).
            throw new RuntimeException(basename($comando[0]).' terminó con error: '.Str::limit(trim($proceso->getErrorOutput()), 300));
        }

        return $proceso->getOutput();
    }
}