<?php

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/*
| Pruebas de las reglas de la entrega en obra: flete por rangos de distancia, pedido mínimo
| y radio de 30 km. Los rangos y el mínimo se fijan aquí para no depender de config/tienda.php.
| RefreshDatabase ya viene de tests/Pest.php.
*/

// Un grado de latitud mide unos 111.195 km: sumando km / 111.195 a la latitud se avanza esa distancia al norte
function puntoAlNorte(float $kilometros): array
{
    return ['latitud' => (string) round(20.5006622 + $kilometros / 111.195, 7), 'longitud' => '-102.3311952'];
}

beforeEach(function () {
    Mail::fake();

    config([
        'tienda.minimo_domicilio' => 1500,
        'tienda.flete' => [
            ['hasta_km' => 10, 'costo' => 300],
            ['hasta_km' => 20, 'costo' => 500],
            ['hasta_km' => 30, 'costo' => 800],
        ],
    ]);

    // La planta de Construblock, con entrega hasta 30 km
    $this->planta = Sucursal::factory()->create([
        'latitud' => 20.5006622,
        'longitud' => -102.3311952,
        'radio_entrega_km' => 30,
    ]);
    $this->block = Producto::factory()->create(['nombre' => 'Block hueco', 'precio' => 20]);

    $this->datos = [
        'nombre_cliente' => 'Ana López',
        'telefono' => '3481234567',
        'tipo_entrega' => 'domicilio',
        'calle' => 'Av. Juárez',
        'numero_exterior' => '120',
        'colonia' => 'Centro',
    ];
});

/* ---------- Flete ---------- */

test('el flete se cobra según la distancia y se suma al total', function (float $kilometros, float $flete) {
    // Dado: 100 blocks de $20 = $2,000
    $this->withSession(['carrito' => [$this->block->id => 100]]);

    // Cuando
    $respuesta = $this->post(route('checkout.store'), puntoAlNorte($kilometros) + $this->datos);

    // Entonces
    $respuesta->assertSessionHasNoErrors();
    expect(Pedido::sole())
        ->costo_envio->toBe(number_format($flete, 2, '.', ''))
        ->total->toBe(number_format(2000 + $flete, 2, '.', ''))
        ->subtotal_productos->toBe(2000.0);
})->with([
    'a 5 km' => [5, 300],
    'a 15 km' => [15, 500],
    'a 25 km' => [25, 800],
]);

test('recoger en planta no cobra flete ni pide mínimo', function () {
    // Dado: un pedido de $100, menor al mínimo de la entrega en obra
    $this->withSession(['carrito' => [$this->block->id => 5]]);

    // Cuando
    $respuesta = $this->post(route('checkout.store'), ['tipo_entrega' => 'recoger'] + $this->datos);

    // Entonces
    $respuesta->assertSessionHasNoErrors();
    expect(Pedido::sole())->costo_envio->toBe('0.00')->total->toBe('100.00');
});

test('con cuánto paga debe alcanzar para los productos más el flete', function () {
    // Dado: $2,000 de productos + $300 de flete
    $this->withSession(['carrito' => [$this->block->id => 100]]);

    // Cuando: le alcanza para los productos, pero no para el flete
    $respuesta = $this->post(route('checkout.store'), ['paga_con' => '2000'] + puntoAlNorte(5) + $this->datos);

    // Entonces
    $respuesta->assertSessionHasErrors(['paga_con' => 'Debes pagar con al menos el total con flete ($2,300.00).']);
    expect(Pedido::count())->toBe(0);
});

test('el cambio se calcula sobre el total con flete', function () {
    // Dado
    $this->withSession(['carrito' => [$this->block->id => 100]]);

    // Cuando
    $this->post(route('checkout.store'), ['paga_con' => '2500'] + puntoAlNorte(5) + $this->datos);

    // Entonces: 2500 - (2000 + 300)
    expect(Pedido::sole()->cambio)->toBe(200.0);
});

/* ---------- Pedido mínimo y radio ---------- */

test('la entrega en obra pide un pedido mínimo', function () {
    // Dado: $1,480 de productos
    $this->withSession(['carrito' => [$this->block->id => 74]]);

    // Cuando
    $respuesta = $this->post(route('checkout.store'), puntoAlNorte(5) + $this->datos);

    // Entonces
    $respuesta->assertSessionHasErrors([
        'tipo_entrega' => 'La entrega en obra es para pedidos desde $1,500.00 (el tuyo es de $1,480.00). Agrega más material o recoge en planta.',
    ]);
    expect(Pedido::count())->toBe(0);
});

test('un pedido justo del mínimo sí se entrega', function () {
    // Dado: 75 blocks de $20 = $1,500
    $this->withSession(['carrito' => [$this->block->id => 75]]);

    // Cuando / Entonces
    $this->post(route('checkout.store'), puntoAlNorte(5) + $this->datos)->assertSessionHasNoErrors();
    expect(Pedido::count())->toBe(1);
});

test('no se entrega a más de 30 km', function () {
    // Dado
    $this->withSession(['carrito' => [$this->block->id => 100]]);

    // Cuando
    $respuesta = $this->post(route('checkout.store'), puntoAlNorte(31) + $this->datos);

    // Entonces
    $respuesta->assertSessionHasErrors(['latitud' => 'Tu ubicación está a 31.0 km y solo entregamos hasta 30 km. Puedes elegir recoger tu pedido en la planta.']);
    expect(Pedido::count())->toBe(0);
});

/* ---------- Vistas ---------- */

test('el checkout muestra el mínimo, los rangos de flete y cuánto falta', function () {
    // Dado: $100 en el carrito
    $this->withSession(['carrito' => [$this->block->id => 5]]);

    // Cuando
    $respuesta = $this->get(route('checkout.create'));

    // Entonces
    $respuesta->assertOk()
        ->assertSee('Para pedidos desde $1,500.00')
        ->assertSee('$300 hasta 10 km')
        ->assertSee('$800 hasta 30 km')
        ->assertSee('Te faltan $1,400.00 para la entrega a domicilio.')
        ->assertSee('"hasta_km":10', false);
});

test('la confirmación y el panel muestran el flete', function () {
    // Dado
    $this->withSession(['carrito' => [$this->block->id => 100]]);
    $this->post(route('checkout.store'), puntoAlNorte(5) + $this->datos);
    $pedido = Pedido::sole();

    // Cuando
    $confirmacion = $this->get(route('pedido.confirmacion', $pedido));
    $panel = $this->actingAs(User::factory()->admin()->create())->get(route('admin.pedidos.show', $pedido));

    // Entonces
    $confirmacion->assertOk()->assertSeeInOrder(['Flete (5.0 km)', '$300.00', 'Total', '$2,300.00']);
    $panel->assertOk()->assertSeeInOrder(['Flete', '$300.00', 'Total', '$2,300.00']);
});
