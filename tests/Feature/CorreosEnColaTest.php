<?php

use App\Mail\PedidoConfirmado;
use App\Mail\PedidoNuevo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;

/*
| Pruebas de los correos en cola (Jobs). Aquí NO se usa Mail::fake(): se usa la cola real
| "database" (la misma del .env) para revisar lo que se guarda en la tabla jobs y luego correr
| el worker. El mailer de pruebas es "array" (phpunit.xml): nada sale de verdad, solo se guarda en memoria.
| RefreshDatabase ya viene de tests/Pest.php.
*/

beforeEach(function () {
    // phpunit.xml usa la cola "sync" (se ejecuta al momento); aquí se quiere ver la cola de verdad
    config(['queue.default' => 'database']);

    Sucursal::factory()->create();
    $this->block = Producto::factory()->create(['nombre' => 'Block hueco', 'precio' => 20]);
    $this->admin = User::factory()->admin()->create(['email' => 'admin@construblock.test']);
    $this->cliente = User::factory()->create(['email' => 'ana@example.com']);

    // Hace un pedido para recoger en planta con la cuenta de Ana
    $this->hacerPedido = fn () => $this->actingAs($this->cliente)
        ->withSession(['carrito' => [$this->block->id => 10]])
        ->post(route('checkout.store'), [
            'nombre_cliente' => 'Ana López',
            'telefono' => '3481234567',
            'tipo_entrega' => 'recoger',
        ]);
});

// Los trabajos de la tabla jobs con su payload ya decodificado.
// Justificación del Query Builder: jobs es una tabla interna de Laravel (la crea la migración
// de la cola) y no tiene modelo Eloquent. Solo se lee en esta prueba; la app nunca la consulta.
function trabajosEnCola(): Collection
{
    return DB::table('jobs')->orderBy('id')->get()
        ->map(fn ($trabajo) => ['trabajo' => $trabajo, 'payload' => json_decode($trabajo->payload, true)]);
}

/** El mensaje que el mailer "array" guardó en memoria al enviarse */
function correosEnviados(): Collection
{
    return collect(app('mailer')->getSymfonyTransport()->messages());
}

test('al confirmar el pedido los correos se guardan en la cola y no se envían al momento', function () {
    // Cuando
    ($this->hacerPedido)()->assertRedirect();

    // Entonces: dos trabajos en la tabla jobs, uno por correo, y ningún correo enviado todavía
    expect(trabajosEnCola()->pluck('payload.displayName')->all())
        ->toBe([PedidoNuevo::class, PedidoConfirmado::class]);
    expect(correosEnviados())->toHaveCount(0);
});

test('cada correo en cola se reintenta hasta 3 veces con espera de 10 y 30 segundos', function () {
    // Cuando
    ($this->hacerPedido)();

    // Entonces
    trabajosEnCola()->each(function (array $cola) {
        expect($cola['payload'])->maxTries->toBe(3)->backoff->toBe('10,30');
    });
});

test('la confirmación del cliente sale 5 segundos después del aviso al admin', function () {
    // Dado
    $this->freezeTime();

    // Cuando
    ($this->hacerPedido)();

    // Entonces: available_at es cuándo el worker ya puede tomar el trabajo
    [$aviso, $confirmacion] = trabajosEnCola()->pluck('trabajo')->all();
    expect($aviso->available_at)->toBe(now()->getTimestamp())
        ->and($confirmacion->available_at)->toBe(now()->addSeconds(5)->getTimestamp());
});

test('el worker envía los correos de la cola a quien corresponde', function () {
    // Dado
    ($this->hacerPedido)();
    $folio = Pedido::sole()->folio;

    // Cuando: pasan los 5 segundos y corre el worker hasta vaciar la cola
    $this->travel(6)->seconds();
    $this->artisan('queue:work', ['--stop-when-empty' => true])->assertSuccessful();

    // Entonces: la cola quedó vacía y salieron los dos correos
    expect(DB::table('jobs')->count())->toBe(0);
    $correos = correosEnviados()->map(fn ($correo) => [
        'para' => $correo->getEnvelope()->getRecipients()[0]->getAddress(),
        'asunto' => $correo->getOriginalMessage()->getSubject(),
    ]);
    expect($correos->all())->toBe([
        ['para' => 'admin@construblock.test', 'asunto' => "Pedido nuevo {$folio} por \$200.00"],
        ['para' => 'ana@example.com', 'asunto' => "Recibimos tu pedido {$folio}"],
    ]);
});

test('si la cola falla el pedido se guarda igual y el error queda registrado', function () {
    // Dado: la cola no funciona (por ejemplo, se perdió la conexión)
    Exceptions::fake();
    Mail::shouldReceive('to')->andThrow(new RuntimeException('La cola no responde'));

    // Cuando
    $respuesta = ($this->hacerPedido)();

    // Entonces: el cliente llega a su confirmación sin ver el error
    $pedido = Pedido::sole();
    $respuesta->assertRedirect(route('pedido.confirmacion', $pedido));
    Exceptions::assertReported(fn (RuntimeException $error) => $error->getMessage() === 'La cola no responde');
});
