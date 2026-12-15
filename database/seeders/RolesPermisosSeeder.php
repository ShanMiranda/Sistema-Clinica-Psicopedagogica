<?php

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Sincroniza el catálogo de config/clinica.php con la base de datos.
 * Es idempotente: puede ejecutarse de nuevo para agregar roles o permisos nuevos.
 */
class RolesPermisosSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (config('clinica.permisos') as $clave => [$modulo, $nombre]) {
                Permiso::updateOrCreate(['clave' => $clave], ['modulo' => $modulo, 'nombre' => $nombre]);
            }

            foreach (config('clinica.roles') as $clave => $def) {
                $rol = Rol::updateOrCreate(['clave' => $clave], [
                    'nombre' => $def['nombre'],
                    'descripcion' => $def['descripcion'],
                    'es_clinico' => $def['es_clinico'],
                    'es_sistema' => true,
                    'prioridad' => $def['prioridad'],
                ]);
                $ids = Permiso::whereIn('clave', $def['permisos'])->pluck('id');
                $rol->permisos()->sync($ids);
            }
        });
    }
}