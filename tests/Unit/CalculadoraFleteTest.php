<?php

use App\Services\CalculadoraFlete;

/*
| Prueba unitaria de CalculadoraFlete: solo la regla de los rangos, sin base de datos ni config.
| Los rangos se pasan al crearla (en la app vienen de config/tienda.php).
*/

function calculadoraFlete(): CalculadoraFlete
{
    return new CalculadoraFlete([
        ['hasta_km' => 10, 'costo' => 300],
        ['hasta_km' => 20, 'costo' => 500],
        ['hasta_km' => 30, 'costo' => 800],
    ]);
}

test('cobra el primer rango en el que cabe la distancia', function (float $kilometros, float $costo) {
    expect(calculadoraFlete()->costo($kilometros))->toBe($costo);
})->with([
    'en la planta' => [0, 300],
    'a 5 km' => [5, 300],
    'justo en 10 km' => [10, 300],
    'apenas pasando 10 km' => [10.01, 500],
    'a 20 km' => [20, 500],
    'a 25 km' => [25, 800],
    'justo en 30 km' => [30, 800],
]);

test('más lejos que el último rango cobra el último', function () {
    expect(calculadoraFlete()->costo(45))->toBe(800.0);
});
