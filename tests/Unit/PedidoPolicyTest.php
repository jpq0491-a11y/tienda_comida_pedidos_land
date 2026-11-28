<?php

use App\Models\Pedido;
use App\Models\User;
use App\Policies\PedidoPolicy;

/*
| Prueba unitaria de PedidoPolicy: solo revisa la regla, sin base de datos ni peticiones.
| Los modelos se arman en memoria (new User / new Pedido) y no se guardan.
*/

function usuario(int $id, string $rol): User
{
    // id y rol no están en $fillable: se asignan directo como propiedades
    $usuario = new User;
    $usuario->id = $id;
    $usuario->rol = $rol;

    return $usuario;
}

function pedidoDe(?int $userId): Pedido
{
    $pedido = new Pedido;
    $pedido->user_id = $userId;

    return $pedido;
}

test('el cliente puede ver su propio pedido', function () {
    expect((new PedidoPolicy)->view(usuario(1, 'cliente'), pedidoDe(1)))->toBeTrue();
});

test('el cliente no puede ver el pedido de otro cliente', function () {
    expect((new PedidoPolicy)->view(usuario(1, 'cliente'), pedidoDe(2)))->toBeFalse();
});

test('el cliente no puede ver un pedido de invitado', function () {
    expect((new PedidoPolicy)->view(usuario(1, 'cliente'), pedidoDe(null)))->toBeFalse();
});

test('el admin puede ver cualquier pedido', function (?int $userId) {
    expect((new PedidoPolicy)->view(usuario(9, 'admin'), pedidoDe($userId)))->toBeTrue();
})->with([
    'de un cliente' => [1],
    'de invitado' => [null],
]);
