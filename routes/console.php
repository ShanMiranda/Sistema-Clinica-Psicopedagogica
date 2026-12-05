<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tareas programadas. En el servidor se activan con una sola entrada de cron:
// * * * * * cd /ruta/al/proyecto && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('clinica:limpiar-temporales')->hourly();

// Respaldo diario de la base de datos y de los archivos privados, con verificación y depuración por retención.
Schedule::command('clinica:respaldo')->dailyAt('02:17')->withoutOverlapping();