<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Configuración de Pest
|--------------------------------------------------------------------------
|
| Todos los tests de Pest dentro de tests/Feature usan el TestCase de Laravel
| (para poder hacer peticiones, actingAs, etc.) y RefreshDatabase, que deja la
| base de datos de pruebas vacía antes de cada test.
|
| Los tests viejos escritos como clases de PHPUnit no se ven afectados: siguen
| declarando su propio "use RefreshDatabase".
|
| preventStrayRequests: ninguna prueba sale a internet (por ejemplo a la API de Telegram).
| Si una petición HTTP no está simulada con Http::fake(), la prueba falla.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => Http::preventStrayRequests())
    ->in('Feature');
