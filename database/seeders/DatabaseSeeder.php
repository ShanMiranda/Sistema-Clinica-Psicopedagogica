<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Datos iniciales obligatorios. No crea usuarios: el primer coordinador
     * se crea con `php artisan clinica:crear-coordinador` y credenciales propias.
     */
    public function run(): void
    {
        $this->call([
            RolesPermisosSeeder::class,
            CatalogosSeeder::class,
        ]);
    }
}