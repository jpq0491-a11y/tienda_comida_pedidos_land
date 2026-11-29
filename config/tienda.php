<?php

/*
| Datos del negocio que se muestran en la tienda pública.
| La dirección, el teléfono y el radio de entrega están en la tabla "sucursales"; aquí va lo que
| no necesita base de datos. Para cambiarlo basta con editar este archivo.
| Se lee con config('tienda.horario').
*/

return [

    'horario' => [
        'Lunes a viernes' => '7:00 a 17:00',
        'Sábado' => '7:00 a 14:00',
        'Domingo' => 'Cerrado',
    ],

    // Cuántas unidades de un mismo producto se pueden tener en el carrito (piezas, m² o toneladas)
    'maximo_por_producto' => 5000,

    // La entrega en obra es solo para pedidos desde este monto (sin contar el flete).
    // Recoger en planta no tiene mínimo.
    'minimo_domicilio' => 1500,

    // Flete por rangos de distancia en línea recta desde la planta (lo usa App\Services\CalculadoraFlete).
    // Ordenados de menor a mayor: se cobra el primer rango en el que cabe la distancia.
    // Precios de ejemplo: el negocio los ajusta aquí.
    'flete' => [
        ['hasta_km' => 10, 'costo' => 300],
        ['hasta_km' => 20, 'costo' => 500],
        ['hasta_km' => 30, 'costo' => 800],
    ],

];
