<?php

namespace App\Services\Sistema;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Estado técnico del servidor y de la base de datos. Solo metadatos: versiones, tamaños,
 * conexiones y configuración relevante. Nunca credenciales ni contenido de las tablas.
 */
class EstadoSistema
{
    public function resumen(): array
    {
        return [
            'aplicacion' => [
                'Entorno' => app()->environment(),
                'Modo depuración (APP_DEBUG)' => config('app.debug') ? 'Activado' : 'Desactivado',
                'URL' => config('app.url'),
                'Zona horaria' => config('app.timezone'),
                'Laravel' => app()->version(),
                'PHP' => PHP_VERSION,
                'Sesiones' => config('session.driver').' · '.config('session.lifetime').' min · cookie segura: '.(config('session.secure') ? 'sí' : 'no'),
                'Correo' => config('mail.default'),
                'Colas' => config('queue.default'),
                'Mantenimiento' => app()->isDownForMaintenance() ? 'Activado' : 'Desactivado',
            ],
            'base' => $this->baseDeDatos(),
            'tablas' => $this->tablas(),
            'almacenamiento' => $this->almacenamiento(),
            'migraciones_pendientes' => $this->migracionesPendientes(),
        ];
    }

    public function baseDeDatos(): array
    {
        $c = DB::connection();

        return [
            'Motor' => DB::selectOne('select version() as v')->v,
            'Base de datos' => $c->getDatabaseName(),
            'Tamaño' => $this->legible((int) DB::selectOne('select pg_database_size(current_database()) as t')->t),
            'Conexiones activas' => DB::selectOne('select count(*) as n from pg_stat_activity where datname = current_database()')->n,
            'Extensiones' => collect(DB::select('select extname, extversion from pg_extension order by extname'))->map(fn ($e) => "{$e->extname} {$e->extversion}")->implode(', '),
        ];
    }

    /** Tablas con su tamaño y número aproximado de filas (estadísticas de PostgreSQL). */
    public function tablas(): array
    {
        return collect(DB::select(<<<'SQL'
            select c.relname as tabla, pg_total_relation_size(c.oid) as bytes, greatest(c.reltuples, 0)::bigint as filas
            from pg_class c join pg_namespace n on n.oid = c.relnamespace
            where c.relkind = 'r' and n.nspname = current_schema()
            order by pg_total_relation_size(c.oid) desc
        SQL))->map(fn ($t) => ['tabla' => $t->tabla, 'tamano' => $this->legible((int) $t->bytes), 'filas' => (int) $t->filas])->all();
    }

    public function almacenamiento(): array
    {
        $libre = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return [
            'Espacio libre en el disco' => $libre === false ? '—' : $this->legible((int) $libre).($total ? ' de '.$this->legible((int) $total) : ''),
            'Archivos privados (documentos y evidencias)' => $this->legible($this->tamanoCarpeta(storage_path('app/private'))),
            'Respaldos' => $this->legible($this->tamanoCarpeta(storage_path('app/respaldos'))),
            'Registro de eventos (laravel.log)' => is_file(storage_path('logs/laravel.log')) ? $this->legible(filesize(storage_path('logs/laravel.log'))) : 'Sin archivo',
        ];
    }

    public function migracionesPendientes(): int
    {
        try {
            Artisan::call('migrate:status', ['--pending' => true, '--no-ansi' => true]);

            return substr_count(Artisan::output(), 'Pending');
        } catch (\Throwable) {
            return 0;
        }
    }

    public function espacioLibreBytes(): ?int
    {
        $libre = @disk_free_space(storage_path());

        return $libre === false ? null : (int) $libre;
    }

    public function legible(int $bytes): string
    {
        $unidades = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $valor = $bytes;
        while ($valor >= 1024 && $i < count($unidades) - 1) {
            $valor /= 1024;
            $i++;
        }

        return ($i ? number_format($valor, 1) : $valor).' '.$unidades[$i];
    }

    private function tamanoCarpeta(string $ruta): int
    {
        if (! is_dir($ruta)) {
            return 0;
        }
        $total = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($ruta, \FilesystemIterator::SKIP_DOTS)) as $archivo) {
            $total += $archivo->getSize();
        }

        return $total;
    }
}