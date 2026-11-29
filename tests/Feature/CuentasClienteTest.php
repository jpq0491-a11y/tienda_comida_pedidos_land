<?php

use App\Mail\PedidoConfirmado;
use App\Mail\PedidoNuevo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/*
| Pruebas de las cuentas de cliente: registro y login (a dónde llevan), navbar de la tienda,
| cerrar sesión, pedido ligado a la cuenta, datos sugeridos en el checkout y correo de confirmación.
| RefreshDatabase ya viene de tests/Pest.php.
*/

beforeEach(function () {
    // Mail::fake(): ningún correo sale de verdad, solo se registra para revisarlo
    Mail::fake();

    $this->sucursal = Sucursal::factory()->create(['nombre' => 'Sucursal Centro']);
    $this->taco = Producto::factory()->create(['nombre' => 'Taco al pastor', 'precio' => 20, 'disponible' => true]);

    $this->datos = [
        'nombre_cliente' => 'Ana López',
        'telefono' => '5512345678',
        'tipo_entrega' => 'recoger',
    ];
});

/* ---------- Registro e inicio de sesión ---------- */

test('al registrarse se crea un cliente y va a la tienda', function () {
    // Cuando
    $respuesta = $this->post(route('register.store'), [
        'name' => 'Ana López',
        'email' => 'ana@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    // Entonces: el rol lo pone el valor por defecto de la columna, no el formulario
    $respuesta->assertRedirect(route('home'));
    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', ['email' => 'ana@example.com', 'rol' => 'cliente']);
});

test('el registro no deja elegir el rol de admin', function () {
    // Cuando: alguien agrega rol=admin al formulario a mano
    $this->post(route('register.store'), [
        'name' => 'Tramposo',
        'email' => 'tramposo@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'rol' => 'admin',
    ]);

    // Entonces
    $this->assertDatabaseHas('users', ['email' => 'tramposo@example.com', 'rol' => 'cliente']);
});

test('después de entrar el cliente regresa a la página que quería ver', function () {
    // Dado: un invitado intenta abrir Mis pedidos y lo mandan al login
    $cliente = User::factory()->create();
    $this->get(route('mis-pedidos.index'))->assertRedirect(route('login'));

    // Cuando
    $respuesta = $this->post(route('login.store'), ['email' => $cliente->email, 'password' => 'password']);

    // Entonces
    $respuesta->assertRedirect(route('mis-pedidos.index'));
});

test('el login y el registro desde Vue piden cargar la tienda completa', function () {
    // Dado: el formulario de login es una página de Inertia (manda la cabecera X-Inertia)
    $cliente = User::factory()->create();

    // Cuando
    $respuesta = $this->withHeaders(['X-Inertia' => 'true'])
        ->post(route('login.store'), ['email' => $cliente->email, 'password' => 'password']);

    // Entonces: 409 + X-Inertia-Location es la forma de Inertia de pedir una carga completa
    $respuesta->assertStatus(409)->assertHeader('X-Inertia-Location', route('home'));
});

/* ---------- Navbar y cerrar sesión ---------- */

test('el invitado ve iniciar sesión y registrarse en la navbar', function () {
    // Cuando
    $respuesta = $this->get(route('home'));

    // Entonces
    $respuesta->assertOk()
        ->assertSee(route('login'))
        ->assertSee(route('register'))
        ->assertDontSee('Cerrar sesión');
});

test('el cliente ve su nombre, mis pedidos y cerrar sesión en la navbar', function () {
    // Dado
    $cliente = User::factory()->create(['name' => 'Ana López']);

    // Cuando
    $respuesta = $this->actingAs($cliente)->get(route('catalogo'));

    // Entonces
    $respuesta->assertOk()
        ->assertSee('Ana López')
        ->assertSee(route('mis-pedidos.index'))
        ->assertSee('Cerrar sesión')
        ->assertDontSee('Iniciar sesión')
        ->assertDontSee(route('admin.inicio'));
});

test('al cerrar sesión regresa a la tienda con un mensaje', function () {
    // Dado
    $cliente = User::factory()->create();

    // Cuando
    $respuesta = $this->actingAs($cliente)->post(route('logout'));

    // Entonces
    $respuesta->assertRedirect(route('home'))->assertSessionHas('exito');
    $this->assertGuest();
});

/* ---------- Pedido ligado a la cuenta ---------- */

test('el pedido del cliente con sesión queda ligado a su cuenta', function () {
    // Dado
    $cliente = User::factory()->create();

    // Cuando
    $this->actingAs($cliente)
        ->withSession(['carrito' => [$this->taco->id => 2]])
        ->post(route('checkout.store'), $this->datos);

    // Entonces
    expect(Pedido::sole()->user_id)->toBe($cliente->id);
});

test('el invitado sigue comprando sin cuenta', function () {
    // Cuando
    $this->withSession(['carrito' => [$this->taco->id => 1]])
        ->post(route('checkout.store'), $this->datos);

    // Entonces
    expect(Pedido::sole()->user_id)->toBeNull();
});

/* ---------- Datos sugeridos en el checkout ---------- */

test('el checkout sugiere el nombre de la cuenta y el teléfono y domicilio de sus últimos pedidos', function () {
    // Dado: un pedido a domicilio viejo, uno más nuevo y, al final, uno para recoger
    $cliente = User::factory()->create(['name' => 'Ana Cuenta']);
    Pedido::factory()->for($cliente)->for($this->sucursal)->domicilio()->create(['calle' => 'Calle Vieja', 'telefono' => '3450000001']);
    Pedido::factory()->for($cliente)->for($this->sucursal)->domicilio()->create(['calle' => 'Calle Nueva', 'telefono' => '3450000002']);
    Pedido::factory()->for($cliente)->for($this->sucursal)->create(['tipo_entrega' => 'recoger', 'telefono' => '3459999999']);

    // Cuando
    $respuesta = $this->actingAs($cliente)
        ->withSession(['carrito' => [$this->taco->id => 1]])
        ->get(route('checkout.create'));

    // Entonces: teléfono del último pedido; domicilio del último pedido A DOMICILIO
    $respuesta->assertOk()
        ->assertSee('value="Ana Cuenta"', false)
        ->assertSee('value="3459999999"', false)
        ->assertSee('value="Calle Nueva"', false)
        ->assertDontSee('Calle Vieja')
        ->assertSee('Este pedido se guardará en tu cuenta');
});

test('el checkout no sugiere datos de otro cliente', function () {
    // Dado
    $cliente = User::factory()->create();
    Pedido::factory()->for(User::factory())->for($this->sucursal)->domicilio()->create(['calle' => 'Calle Ajena', 'telefono' => '3458887777']);

    // Cuando
    $respuesta = $this->actingAs($cliente)
        ->withSession(['carrito' => [$this->taco->id => 1]])
        ->get(route('checkout.create'));

    // Entonces
    $respuesta->assertOk()->assertDontSee('Calle Ajena')->assertDontSee('3458887777');
});

test('lo que escribió el cliente gana sobre lo sugerido tras un error', function () {
    // Dado: el servidor regresó el formulario con otra calle (old input)
    $cliente = User::factory()->create();
    Pedido::factory()->for($cliente)->for($this->sucursal)->domicilio()->create(['calle' => 'Calle Guardada']);

    // Cuando
    $respuesta = $this->actingAs($cliente)
        ->withSession(['carrito' => [$this->taco->id => 1], '_old_input' => ['calle' => 'Calle Escrita']])
        ->get(route('checkout.create'));

    // Entonces
    $respuesta->assertSee('value="Calle Escrita"', false)->assertDontSee('Calle Guardada');
});

test('el formulario marca de quién es el borrador del navegador', function () {
    // Dado
    $cliente = User::factory()->create();
    $carrito = ['carrito' => [$this->taco->id => 1]];

    // Entonces: el JS descarta el borrador si es de otra persona
    $this->withSession($carrito)->get(route('checkout.create'))
        ->assertSee('data-cuenta="invitado"', false);
    $this->actingAs($cliente)->withSession($carrito)->get(route('checkout.create'))
        ->assertSee('data-cuenta="'.$cliente->id.'"', false);
});

/* ---------- Correo de confirmación ---------- */

test('el cliente con cuenta recibe su confirmación y el admin su aviso', function () {
    // Dado
    User::factory()->admin()->create(['email' => 'admin@tienda.test']);
    $cliente = User::factory()->create(['email' => 'ana@example.com']);

    // Cuando
    $this->actingAs($cliente)
        ->withSession(['carrito' => [$this->taco->id => 1]])
        ->post(route('checkout.store'), $this->datos);

    // Entonces: cada quien recibe el suyo
    Mail::assertQueued(PedidoConfirmado::class, fn ($correo) => $correo->hasTo('ana@example.com') && ! $correo->hasTo('admin@tienda.test'));
    Mail::assertQueued(PedidoNuevo::class, fn ($correo) => $correo->hasTo('admin@tienda.test') && ! $correo->hasTo('ana@example.com'));
});

test('el invitado no recibe confirmación porque no da correo', function () {
    // Dado
    User::factory()->admin()->create();

    // Cuando
    $this->withSession(['carrito' => [$this->taco->id => 1]])
        ->post(route('checkout.store'), $this->datos);

    // Entonces
    Mail::assertNotQueued(PedidoConfirmado::class);
    Mail::assertQueued(PedidoNuevo::class);
});

test('el correo de confirmación muestra el pedido y enlaza a mis pedidos', function () {
    // Dado
    $pedido = Pedido::factory()->for(User::factory())->for($this->sucursal)
        ->conProductos([$this->taco->id => 3])->create();

    // Cuando
    $correo = new PedidoConfirmado($pedido);

    // Entonces
    $correo->assertHasSubject("Recibimos tu pedido {$pedido->folio}");
    $correo->assertSeeInHtml($pedido->folio);
    $correo->assertSeeInHtml('Taco al pastor');
    $correo->assertSeeInHtml('$60.00');
    $correo->assertSeeInHtml(route('mis-pedidos.show', $pedido));
});
