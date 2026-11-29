<?php

use App\Mail\ResumenVentas;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;

/*
| Pruebas del resumen diario de ventas: el comando ventas:resumen-diario, su correo (ResumenVentas)
| y que esté programado a las 22:00 en routes/console.php.
| RefreshDatabase ya viene de tests/Pest.php.
*/

beforeEach(function () {
    Mail::fake();
    // Hora fija para que "hoy" y "ayer" no cambien si la prueba corre cerca de la medianoche
    $this->travelTo(now()->setDate(2026, 11, 28)->setTime(21, 0));

    $this->planta = Sucursal::factory()->create();
    $this->block = Producto::factory()->create(['nombre' => 'Block hueco', 'precio' => 20, 'unidad' => 'pieza']);
    $this->grava = Producto::factory()->create(['nombre' => 'Grava', 'precio' => 450, 'unidad' => 'tonelada']);
    $this->admin = User::factory()->admin()->create(['email' => 'admin@construblock.test']);
});

// Pedido de hoy con sus productos; el total se calcula de los productos (PedidoFactory::conProductos)
function pedidoDelDia(array $cantidades, array $datos = []): Pedido
{
    return Pedido::factory()->for(Sucursal::first())->conProductos($cantidades)->create($datos);
}

// El correo que el comando puso en la cola
function resumenEnviado(): ResumenVentas
{
    return Mail::queued(ResumenVentas::class)->sole();
}

/* ---------- Comando ---------- */

test('manda un solo correo con el resumen a todos los administradores', function () {
    // Dado: un segundo admin y un cliente (el cliente no lo recibe)
    User::factory()->admin()->create(['email' => 'dueno@construblock.test']);
    User::factory()->create(['email' => 'cliente@example.com']);
    pedidoDelDia([$this->block->id => 10]);

    // Cuando
    $this->artisan('ventas:resumen-diario')
        ->expectsOutputToContain('Resumen del 28/11/2026 enviado a 2 administrador(es)')
        ->assertSuccessful();

    // Entonces
    Mail::assertQueuedCount(1);
    expect(resumenEnviado())
        ->hasTo('admin@construblock.test')->toBeTrue()
        ->hasTo('dueno@construblock.test')->toBeTrue()
        ->hasTo('cliente@example.com')->toBeFalse();
});

test('suma las ventas del día sin contar los cancelados ni los de otros días', function () {
    // Dado: $200 + $900 hoy, un cancelado de hoy y uno de ayer
    pedidoDelDia([$this->block->id => 10]);
    pedidoDelDia([$this->grava->id => 2], ['estado' => 'entregado']);
    pedidoDelDia([$this->block->id => 50], ['estado' => 'cancelado']);
    pedidoDelDia([$this->block->id => 70], ['created_at' => now()->subDay()]);

    // Cuando
    $this->artisan('ventas:resumen-diario')->assertSuccessful();

    // Entonces
    $correo = resumenEnviado();
    $correo->assertHasSubject('Resumen de ventas del 28/11/2026: $1,100.00');
    $correo->assertSeeInHtml('Pedidos:</strong> 2', false)
        ->assertSeeInHtml('Cancelados:</strong> 1 (no se suman al total)', false)
        ->assertDontSeeInHtml('$1,400.00');
});

test('separa el flete y cuenta los pedidos a domicilio', function () {
    // Dado: uno a domicilio con $300 de flete y uno para recoger
    pedidoDelDia([$this->block->id => 100], ['tipo_entrega' => 'domicilio'])
        ->update(['costo_envio' => 300, 'total' => 2300]);
    pedidoDelDia([$this->block->id => 10]);

    // Cuando
    $this->artisan('ventas:resumen-diario')->assertSuccessful();

    // Entonces
    resumenEnviado()
        ->assertSeeInHtml('(1 a domicilio, 1 para recoger en planta)')
        ->assertSeeInHtml('Total vendido:</strong> $2,500.00', false)
        ->assertSeeInHtml('De eso, flete:</strong> $300.00', false);
});

test('junta el material vendido por producto, del mayor importe al menor', function () {
    // Dado: blocks en dos pedidos (10 + 15 = 25 piezas, $500) y grava en uno (2 toneladas, $900)
    pedidoDelDia([$this->block->id => 10]);
    pedidoDelDia([$this->block->id => 15, $this->grava->id => 2]);

    // Cuando
    $this->artisan('ventas:resumen-diario')->assertSuccessful();

    // Entonces
    resumenEnviado()->assertSeeInOrderInHtml([
        'Material vendido',
        'Grava', '2', 'tonelada', '$900.00',
        'Block hueco', '25', 'pieza', '$500.00',
    ]);
});

test('usa el precio que se cobró en el pedido, no el precio actual', function () {
    // Dado: se vendieron a $20 y después subió el precio
    pedidoDelDia([$this->block->id => 10]);
    $this->block->update(['precio' => 35]);

    // Cuando
    $this->artisan('ventas:resumen-diario')->assertSuccessful();

    // Entonces
    resumenEnviado()->assertSeeInOrderInHtml(['Block hueco', '10', 'pieza', '$200.00'])
        ->assertDontSeeInHtml('$350.00');
});

test('sin pedidos se manda igual y avisa que no hubo ventas', function () {
    // Cuando
    $this->artisan('ventas:resumen-diario')->assertSuccessful();

    // Entonces
    $correo = resumenEnviado();
    $correo->assertHasSubject('Resumen de ventas del 28/11/2026: $0.00');
    $correo->assertSeeInHtml('Hoy no hubo pedidos.')->assertDontSeeInHtml('Material vendido');
});

test('con --fecha hace el resumen de otro día', function () {
    // Dado: un pedido de ayer y uno de hoy
    pedidoDelDia([$this->grava->id => 1], ['created_at' => now()->subDay()]);
    pedidoDelDia([$this->block->id => 10]);

    // Cuando
    $this->artisan('ventas:resumen-diario', ['--fecha' => '2026-11-27'])->assertSuccessful();

    // Entonces: solo el de ayer
    resumenEnviado()->assertHasSubject('Resumen de ventas del 27/11/2026: $450.00');
});

test('rechaza una fecha mal escrita o que no existe', function (string $fecha) {
    // Cuando / Entonces
    $this->artisan('ventas:resumen-diario', ['--fecha' => $fecha])
        ->expectsOutput('La fecha debe tener el formato AAAA-MM-DD, por ejemplo 2026-11-28.')
        ->assertFailed();
    Mail::assertNothingQueued();
})->with([
    'texto' => ['ayer'],
    'día primero' => ['28-11-2026'],
    'día que no existe' => ['2026-02-30'],
]);

test('sin administradores no manda nada', function () {
    // Dado
    $this->admin->delete();

    // Cuando / Entonces
    $this->artisan('ventas:resumen-diario')
        ->expectsOutput('No hay administradores a quién mandar el resumen.')
        ->assertSuccessful();
    Mail::assertNothingQueued();
});

/* ---------- Programación ---------- */

test('el resumen está programado todos los días a las 22:00', function () {
    // Dado: las tareas registradas en routes/console.php
    $tarea = collect(app(Schedule::class)->events())
        ->first(fn (Event $evento) => str_contains($evento->command, 'ventas:resumen-diario'));

    // Entonces: 0 22 * * * = minuto 0, hora 22, cualquier día
    expect($tarea)->not->toBeNull()
        ->expression->toBe('0 22 * * *')
        ->withoutOverlapping->toBeTrue();
});

test('el correo del resumen va en cola y se reintenta', function () {
    // Dado
    $correo = new ResumenVentas(today(), Pedido::all());

    // Entonces
    expect($correo)->toBeInstanceOf(ShouldQueue::class)
        ->tries->toBe(3)
        ->backoff->toBe([10, 30]);
});
