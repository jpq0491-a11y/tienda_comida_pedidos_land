<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Tareas programadas (Task Scheduling).
| Laravel no las corre solo: en el servidor un cron llama cada minuto a `php artisan schedule:run`,
| y ese revisa qué toca a esa hora. En local se usa `php artisan schedule:work` (se queda revisando)
| o `php artisan schedule:test` (corre una tarea al momento, para probarla).
| Las horas son de la zona horaria de config/app.php (America/Mexico_City).
*/

// Resumen de ventas del día a los administradores, a las 22:00, cuando la planta ya cerró
Schedule::command('ventas:resumen-diario')
    ->dailyAt('22:00')
    ->withoutOverlapping();
