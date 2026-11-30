<?php

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;

/*
| Pruebas del ticket del pedido en PDF (TicketPedidoController + vista pdf/ticket-pedido).
| Lo descargan el dueño del pedido, el admin y el invitado que hizo el pedido en ese navegador (PedidoPolicy@view).
| RefreshDatabase ya viene de tests/Pest.php.
*/

beforeEach(function () {
    $this->planta = Sucursal::factory()->create(['nombre' => 'Planta Construblock']);
    $this->block = Producto::factory()->create(['nombre' => 'Block hueco', 'precio' => 20, 'unidad' => 'pieza']);
    $this->cliente = User::factory()->create();
    $this->pedido = Pedido::factory()->for($this->cliente)->for($this->planta)
        ->conProductos([$this->block->id => 100])->create();
});

/* ---------- Quién lo descarga ---------- */

test('el dueño del pedido descarga su ticket en PDF', function () {
    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get(route('pedido.ticket', $this->pedido));

    // Entonces: es un PDF de verdad (empieza con %PDF) y se descarga con el folio en el nombre
    $respuesta->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload("ticket-{$this->pedido->folio}.pdf");
    expect($respuesta->getContent())->toStartWith('%PDF');
});

test('el admin descarga el ticket de cualquier pedido', function () {
    // Cuando
    $respuesta = $this->actingAs(User::factory()->admin()->create())->get(route('pedido.ticket', $this->pedido));

    // Entonces
    $respuesta->assertOk()->assertDownload("ticket-{$this->pedido->folio}.pdf");
});

test('un cliente no descarga el ticket de otro (403)', function () {
    // Cuando
    $respuesta = $this->actingAs(User::factory()->create())->get(route('pedido.ticket', $this->pedido));

    // Entonces
    $respuesta->assertForbidden();
});

test('un invitado no descarga el ticket de un pedido con cuenta (403)', function () {
    // Cuando: aunque tenga el folio, el pedido es de una cuenta
    $respuesta = $this->withSession(['pedidos_invitado' => [$this->pedido->folio]])
        ->get(route('pedido.ticket', $this->pedido));

    // Entonces
    $respuesta->assertForbidden();
});

/* ---------- Invitado: solo desde el navegador donde hizo el pedido ---------- */

test('el invitado que hace un pedido ve el botón y descarga su ticket', function () {
    // Dado: compra sin cuenta
    $producto = Producto::factory()->create();
    $this->withSession(['carrito' => [$producto->id => 2]])
        ->post(route('checkout.store'), ['nombre_cliente' => 'Invitado', 'telefono' => '3481234567', 'tipo_entrega' => 'recoger']);
    $pedido = Pedido::latest('id')->first();

    // Cuando / Entonces: su folio quedó en la sesión
    expect($pedido->user_id)->toBeNull()
        ->and(session('pedidos_invitado'))->toBe([$pedido->folio]);
    $this->get(route('pedido.confirmacion', $pedido))
        ->assertSee('Descargar ticket')
        ->assertSee('Tel. 3481234567');
    $this->get(route('pedido.ticket', $pedido))
        ->assertOk()
        ->assertDownload("ticket-{$pedido->folio}.pdf");
});

test('otra persona con el folio de un pedido de invitado no lo descarga (403)', function () {
    // Dado: pedido de invitado hecho en otro navegador (esta sesión no tiene su folio)
    $pedido = Pedido::factory()->for($this->planta)->create(['user_id' => null]);

    // Cuando / Entonces
    $this->get(route('pedido.confirmacion', $pedido))->assertDontSee('Descargar ticket');
    $this->get(route('pedido.ticket', $pedido))->assertForbidden();
});

test('el folio guardado en la sesión no sirve para el pedido de otro invitado', function () {
    $mio = Pedido::factory()->for($this->planta)->create(['user_id' => null]);
    $otro = Pedido::factory()->for($this->planta)->create(['user_id' => null]);

    $this->withSession(['pedidos_invitado' => [$mio->folio]])
        ->get(route('pedido.ticket', $otro))
        ->assertForbidden();
});

test('con un folio que no existe responde 404', function () {
    // Cuando
    $respuesta = $this->actingAs($this->cliente)->get('/pedido/CB-NOEXISTE/ticket');

    // Entonces
    $respuesta->assertNotFound();
});

/* ---------- Botón y contenido ---------- */

test('la confirmación muestra el botón del ticket solo a quien lo puede descargar', function () {
    // Dado
    $confirmacion = route('pedido.confirmacion', $this->pedido);

    // Entonces: el dueño lo ve; un invitado con el enlace de la confirmación, no
    $this->actingAs($this->cliente)->get($confirmacion)
        ->assertSee('Descargar ticket')->assertSee(route('pedido.ticket', $this->pedido));
    auth()->logout();
    $this->get($confirmacion)->assertOk()->assertDontSee('Descargar ticket');
});

test('el panel muestra el botón del ticket en el detalle del pedido', function () {
    // Cuando
    $respuesta = $this->actingAs(User::factory()->admin()->create())->get(route('admin.pedidos.show', $this->pedido));

    // Entonces
    $respuesta->assertOk()->assertSee('Ticket PDF')->assertSee(route('pedido.ticket', $this->pedido));
});

test('el ticket trae el folio, la planta, el material, el flete y el total', function () {
    // Dado: pedido a domicilio de $2,000 en blocks + $300 de flete
    $pedido = Pedido::factory()->domicilio()->for($this->planta)
        ->conProductos([$this->block->id => 100])->create(['nombre_cliente' => 'Ana López']);
    $pedido->update(['costo_envio' => 300, 'total' => 2300]);

    // Cuando: se arma la vista que dompdf convierte en PDF (el PDF ya armado viene comprimido)
    $vista = $this->view('pdf.ticket-pedido', ['pedido' => $pedido->load('productos', 'sucursal')]);

    // Entonces
    $vista->assertSee("Pedido {$pedido->folio}")
        ->assertSee('Planta Construblock')
        ->assertSee('Ana López')
        ->assertSeeInOrder(['Block hueco', '100', '$20.00 / pieza', '$2,000.00'])
        ->assertSee('Flete: $300.00')
        ->assertSeeInOrder(['Total:', '$2,300.00']);
});

test('el ticket lleva el logo de Construblock incrustado', function () {
    // Cuando
    $vista = $this->view('pdf.ticket-pedido', ['pedido' => $this->pedido->load('productos', 'sucursal')]);

    // Entonces: la imagen va dentro del PDF (data URI), no como archivo ni enlace externo
    $logo = base64_encode(file_get_contents(public_path('images/logo-construblock.jpg')));
    $vista->assertSee('src="data:image/jpeg;base64,'.$logo.'"', false);
});
