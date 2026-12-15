<?php

namespace Database\Seeders;

use App\Models\AreaClinica;
use App\Models\Configuracion;
use Illuminate\Database\Seeder;

class CatalogosSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('clinica.areas_clinicas') as $area) {
            AreaClinica::firstOrCreate(['nombre' => $area['nombre']], ['color' => $area['color'], 'activa' => true]);
        }

        foreach (config('clinica.configuraciones') as $clave => [$valor, $descripcion]) {
            Configuracion::firstOrCreate(['clave' => $clave], ['valor' => $valor, 'descripcion' => $descripcion]);
        }
        foreach (config('clinica.configuraciones_sistema') as $clave => [$valor, $descripcion]) {
            Configuracion::firstOrCreate(['clave' => $clave], ['valor' => $valor, 'descripcion' => $descripcion, 'ambito' => 'sistema']);
        }
    }
}