<?php

use App\Models\Pedido;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
| Pruebas de la sección Clientes del panel: lista con totales e historial de cada cliente.
| RefreshDatabase ya viene de tests/Pest.php.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Admin Jefe']);
    $this->sucursal = Sucursal::factory()->create();
    $this->cliente = User::factory()->create(['name' => 'Ana López']);
});

/* ---------- Acceso ---------- */

test('un invitado es mandado al login', function (string $ruta) {
    // Cuando
    $respuesta = $this->get(route($ruta, $this->cliente));

    // Entonces
    $respuesta->assertRedirect(route('login'));
})->with([
    'lista' => ['admin.clientes.index'],
    'detalle' => ['admin.clientes.show'],
]);

test('un cliente recibe 403', function (string $ruta) {
    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get(route($ruta, $this->cliente));

    // Entonces
    $respuesta->assertForbidden();
})->with([
    'lista' => ['admin.clientes.index'],
    'detalle' => ['admin.clientes.show'],
]);

/* ---------- Lista ---------- */

test('la lista muestra solo clientes con su número de pedidos y total comprado', function () {
    // Dado
    Pedido::factory()->for($this->cliente)->for($this->sucursal)->create(['total' => 100]);
    Pedido::factory()->for($this->cliente)->for($this->sucursal)->create(['total' => 50.50]);
    Pedido::factory()->for($this->sucursal)->create(['user_id' => null, 'total' => 999]); // invitado

    // Cuando
    $respuesta = $this->actingAs($this->admin)->get(route('admin.clientes.index'));

    // Entonces
    $respuesta->assertOk()
        ->assertSee('Ana López')
        ->assertSee('$150.50')
        ->assertDontSee('Admin Jefe</a>', false)
        ->assertDontSee('$999.00');

    $ana = $respuesta->viewData('clientes')->firstWhere('id', $this->cliente->id);
    expect($ana->pedidos_count)->toBe(2);
});

test('un cliente sin pedidos aparece con cero', function () {
    // Cuando
    $respuesta = $this->actingAs($this->admin)->get(route('admin.clientes.index'));

    // Entonces
    $respuesta->assertOk()->assertSee('Ana López')->assertSee('$0.00');
});

test('la lista cuenta los pedidos sin N+1', function () {
    // Dado
    User::factory()->count(5)->create()
        ->each(fn ($cliente) => Pedido::factory()->for($cliente)->for($this->sucursal)->create());

    // Cuando
    DB::enableQueryLog();
    $this->actingAs($this->admin)->get(route('admin.clientes.index'))->assertOk();

    // Entonces: withCount y withSum van como subconsultas dentro de la consulta de usuarios
    $consultas = collect(DB::getQueryLog())->filter(fn ($consulta) => str_contains($consulta['query'], 'pedidos'));
    expect($consultas)->toHaveCount(1);
});

/* ---------- Historial de un cliente ---------- */

test('el historial muestra los pedidos del cliente enlazados al panel de pedidos', function () {
    // Dado
    $suyo = Pedido::factory()->for($this->cliente)->for($this->sucursal)->create(['total' => 80]);
    $ajeno = Pedido::factory()->for(User::factory())->for($this->sucursal)->create();

    // Cuando
    $respuesta = $this->actingAs($this->admin)->get(route('admin.clientes.show', $this->cliente));

    // Entonces
    $respuesta->assertOk()
        ->assertSee($this->cliente->email)
        ->assertSee(route('admin.pedidos.show', $suyo))
        ->assertSee('$80.00')
        ->assertDontSee($ajeno->folio);
});

test('el historial de un admin da 404', function () {
    // Cuando
    $respuesta = $this->actingAs($this->admin)->get(route('admin.clientes.show', $this->admin));

    // Entonces: esta sección es solo para clientes
    $respuesta->assertNotFound();
});

/* ---------- Detalle del pedido ---------- */

test('el detalle del pedido enlaza a la cuenta del cliente o dice invitado', function () {
    // Dado
    $conCuenta = Pedido::factory()->for($this->cliente)->for($this->sucursal)->create();
    $deInvitado = Pedido::factory()->for($this->sucursal)->create(['user_id' => null]);

    // Cuando
    $respuestaCuenta = $this->actingAs($this->admin)->get(route('admin.pedidos.show', $conCuenta));
    $respuestaInvitado = $this->actingAs($this->admin)->get(route('admin.pedidos.show', $deInvitado));

    // Entonces
    $respuestaCuenta->assertSee(route('admin.clientes.show', $this->cliente));
    $respuestaInvitado->assertSee('Invitado (sin cuenta)');
});
