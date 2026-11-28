<?php

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
| Pruebas del historial de compras del cliente (Mis pedidos) y de PedidoPolicy en las rutas.
| RefreshDatabase ya viene de tests/Pest.php.
*/

beforeEach(function () {
    $this->sucursal = Sucursal::factory()->create();
    $this->taco = Producto::factory()->create(['nombre' => 'Taco al pastor', 'precio' => 20]);
    $this->cliente = User::factory()->create();
});

/* ---------- Acceso ---------- */

test('un invitado es mandado al login', function (string $ruta) {
    // Dado
    $pedido = Pedido::factory()->for($this->cliente)->for($this->sucursal)->create();

    // Cuando
    $respuesta = $this->get(route($ruta, $pedido));

    // Entonces
    $respuesta->assertRedirect(route('login'));
})->with([
    'lista' => ['mis-pedidos.index'],
    'detalle' => ['mis-pedidos.show'],
]);

test('un cliente no puede ver el pedido de otro (403)', function () {
    // Dado
    $ajeno = Pedido::factory()->for(User::factory())->for($this->sucursal)->create();

    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get(route('mis-pedidos.show', $ajeno));

    // Entonces
    $respuesta->assertForbidden();
});

test('un cliente no puede ver un pedido de invitado (403)', function () {
    // Dado
    $deInvitado = Pedido::factory()->for($this->sucursal)->create(['user_id' => null]);

    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get(route('mis-pedidos.show', $deInvitado));

    // Entonces
    $respuesta->assertForbidden();
});

test('el admin puede ver el pedido de cualquier cliente', function () {
    // Dado
    $pedido = Pedido::factory()->for($this->cliente)->for($this->sucursal)->create();

    // Cuando
    $respuesta = $this->actingAs(User::factory()->admin()->create())->get(route('mis-pedidos.show', $pedido));

    // Entonces
    $respuesta->assertOk()->assertSee($pedido->folio);
});

/* ---------- Lista ---------- */

test('la lista muestra solo los pedidos del cliente con su resumen', function () {
    // Dado
    $mio = Pedido::factory()->for($this->cliente)->for($this->sucursal)->conProductos([$this->taco->id => 2])->create();
    $ajeno = Pedido::factory()->for(User::factory())->for($this->sucursal)->create();
    $deInvitado = Pedido::factory()->for($this->sucursal)->create(['user_id' => null]);

    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get(route('mis-pedidos.index'));

    // Entonces
    $respuesta->assertOk()
        ->assertSee($mio->folio)
        ->assertSee('2 × Taco al pastor')
        ->assertSee(route('mis-pedidos.show', $mio))
        ->assertDontSee($ajeno->folio)
        ->assertDontSee($deInvitado->folio);
});

test('la lista va del pedido más reciente al más viejo', function () {
    // Dado
    $viejo = Pedido::factory()->for($this->cliente)->for($this->sucursal)->create(['created_at' => now()->subDays(2)]);
    $nuevo = Pedido::factory()->for($this->cliente)->for($this->sucursal)->create(['created_at' => now()]);

    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get(route('mis-pedidos.index'));

    // Entonces
    $respuesta->assertSeeInOrder([$nuevo->folio, $viejo->folio]);
});

test('sin pedidos muestra un mensaje', function () {
    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get(route('mis-pedidos.index'));

    // Entonces
    $respuesta->assertOk()->assertSee('Todavía no tienes pedidos');
});

test('la lista se pagina de 10 en 10', function () {
    // Dado
    Pedido::factory()->count(11)->for($this->cliente)->for($this->sucursal)->create();

    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get(route('mis-pedidos.index'));

    // Entonces
    expect($respuesta->viewData('pedidos'))->toHaveCount(10);
    expect($respuesta->viewData('pedidos')->total())->toBe(11);
});

test('la lista carga los productos sin N+1', function () {
    // Dado
    Pedido::factory()->count(5)->for($this->cliente)->for($this->sucursal)->conProductos([$this->taco->id => 1])->create();

    // Cuando
    DB::enableQueryLog();
    $this->actingAs($this->cliente)->get(route('mis-pedidos.index'))->assertOk();

    // Entonces: una sola consulta a la tabla pivote para los 5 pedidos
    $consultas = collect(DB::getQueryLog())->filter(fn ($consulta) => str_contains($consulta['query'], 'detalle_pedidos'));
    expect($consultas)->toHaveCount(1);
});

/* ---------- Detalle ---------- */

test('el detalle muestra el pedido con el teléfono y el enlace a mis pedidos', function () {
    // Dado
    $pedido = Pedido::factory()->for($this->cliente)->for($this->sucursal)->create(['telefono' => '3451112222']);

    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get(route('mis-pedidos.show', $pedido));

    // Entonces
    $respuesta->assertOk()
        ->assertSee($pedido->folio)
        ->assertSee('3451112222')
        ->assertSee(route('mis-pedidos.index'));
});

test('la confirmación pública no muestra el teléfono a quien no es dueño', function () {
    // Dado
    $pedido = Pedido::factory()->for($this->cliente)->for($this->sucursal)->create(['telefono' => '3459998888']);

    // Cuando: un invitado y otro cliente abren el enlace por folio
    $deInvitado = $this->get(route('pedido.confirmacion', $pedido));
    $deOtro = $this->actingAs(User::factory()->create())->get(route('pedido.confirmacion', $pedido));

    // Entonces
    $deInvitado->assertOk()->assertDontSee('3459998888');
    $deOtro->assertOk()->assertDontSee('3459998888');
});
