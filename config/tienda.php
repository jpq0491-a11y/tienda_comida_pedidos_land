<?php

/*
| Datos del negocio que se muestran en la tienda pública.
| La dirección y el teléfono están en la tabla "sucursales"; aquí va lo que
| no necesita base de datos. Para cambiarlo basta con editar este archivo.
| Se lee con config('tienda.horario').
*/

return [

    'horario' => [
        'Lunes a viernes' => '7:00 a 17:00',
        'Sábado' => '7:00 a 14:00',
        'Domingo' => 'Cerrado',
    ],

    // Cuántas piezas de un mismo producto se pueden tener en el carrito
    'maximo_por_producto' => 20,

];
