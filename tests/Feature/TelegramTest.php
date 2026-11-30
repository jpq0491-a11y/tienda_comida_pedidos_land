<?php

use App\Jobs\AvisarPedidoTelegram;
use App\Jobs\EnviarReporteTelegram;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\Telegram;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

/*
| Telegram: la clase App\Services\Telegram, el aviso de pedido nuevo (checkout + AvisarPedidoTelegram)
| y el reporte en PDF (comando ventas:resumen-diario + EnviarReporteTelegram).
| Nunca se llama a la API real: Http::fake() simula las respuestas de Telegram
| (y tests/Pest.php hace fallar cualquier petición que no esté simulada).
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 21:00'));

    Sucursal::factory()->create(['latitud' => 20.5, 'longitud' => -102.33, 'radio_entrega_km' => 30]);
    $this->block = Producto::factory()->create(['nombre' => 'Block <15>', 'precio' => 2000, 'unidad' => 'pieza']);
});

function configurarTelegram(): void
{
    config(['services.telegram.token' => 'TOKEN', 'services.telegram.chat_id' => '123']);
}

function telegramResponde(int $estado = 200): void
{
    Http::fake(['api.telegram.org/*' => Http::response(
        $estado === 200 ? ['ok' => true] : ['ok' => false, 'description' => 'Unauthorized'],
        $estado,
    )]);
}

/* ---------- App\Services\Telegram ---------- */

test('está configurado solo con token y chat', function (?string $token, ?string $chat, bool $esperado) {
    config(['services.telegram.token' => $token, 'services.telegram.chat_id' => $chat]);

    expect(app(Telegram::class)->configurado())->toBe($esperado);
})->with([
    'con los dos' => ['TOKEN', '123', true],
    'sin token' => [null, '123', false],
    'sin chat' => ['TOKEN', '', false],
    'sin nada' => [null, null, false],
]);

test('manda el mensaje en HTML al chat configurado', function () {
    configurarTelegram();
    telegramResponde();

    app(Telegram::class)->enviarMensaje('<b>Hola</b>');

    Http::assertSent(fn (Request $r) => $r->url() === 'https://api.telegram.org/botTOKEN/sendMessage'
        && $r['chat_id'] === '123'
        && $r['text'] === '<b>Hola</b>'
        && $r['parse_mode'] === 'HTML');
});

test('manda un documento como archivo adjunto', function () {
    configurarTelegram();
    telegramResponde();

    app(Telegram::class)->enviarDocumento('%PDF-contenido', 'reporte.pdf', 'Resumen');

    Http::assertSent(function (Request $r) {
        $partes = collect($r->data())->keyBy('name');

        return $r->url() === 'https://api.telegram.org/botTOKEN/sendDocument'
            && $r->isMultipart()
            && $partes['document']['filename'] === 'reporte.pdf'
            && $partes['document']['contents'] === '%PDF-contenido'
            && $partes['caption']['contents'] === 'Resumen';
    });
});

test('si Telegram responde con error se lanza una excepción (para que la cola reintente)', function () {
    configurarTelegram();
    telegramResponde(401);

    app(Telegram::class)->enviarMensaje('Hola');
})->throws(RequestException::class);

/* ---------- Aviso de pedido nuevo ---------- */

test('al hacer un pedido se manda el aviso a la cola si Telegram está configurado', function () {
    // Dado
    Queue::fake();
    configurarTelegram();

    // Cuando
    $this->withSession(['carrito' => [$this->block->id => 1]])
        ->post(route('checkout.store'), ['nombre_cliente' => 'Ana', 'telefono' => '3481234567', 'tipo_entrega' => 'recoger'])
        ->assertRedirect();

    // Entonces
    Queue::assertPushed(AvisarPedidoTelegram::class, fn ($job) => $job->pedido->nombre_cliente === 'Ana');
});

test('sin Telegram configurado el pedido se guarda igual y no se manda aviso', function () {
    Queue::fake();

    $this->withSession(['carrito' => [$this->block->id => 1]])
        ->post(route('checkout.store'), ['nombre_cliente' => 'Ana', 'telefono' => '3481234567', 'tipo_entrega' => 'recoger'])
        ->assertRedirect();

    expect(Pedido::count())->toBe(1);
    Queue::assertNotPushed(AvisarPedidoTelegram::class);
});

test('el aviso de un pedido a domicilio trae todos sus datos', function () {
    // Dado
    configurarTelegram();
    telegramResponde();
    $pedido = Pedido::factory()->domicilio()->conProductos([$this->block->id => 3])->create([
        'nombre_cliente' => 'Juan Pérez', 'telefono' => '3481234567', 'referencia' => 'Portón verde',
        'notas' => 'Llamar al llegar', 'paga_con' => 7000,
    ]);
    $pedido->update(['costo_envio' => 300, 'total' => 6300]);

    // Cuando
    AvisarPedidoTelegram::dispatchSync($pedido->fresh());

    // Entonces
    Http::assertSent(function (Request $r) use ($pedido) {
        $texto = $r['text'];

        return str_contains($texto, '<b>Pedido nuevo '.$pedido->folio.'</b>')
            && str_contains($texto, 'Juan Pérez · 📞 3481234567')
            && str_contains($texto, '<b>A domicilio</b>')
            && str_contains($texto, 'Referencia: Portón verde')
            && str_contains($texto, 'google.com/maps/search/?api=1&amp;query='.$pedido->latitud.','.$pedido->longitud)
            && str_contains($texto, '3 × Block &lt;15&gt; (pieza): $6,000.00')
            && str_contains($texto, 'Flete: $300.00')
            && str_contains($texto, 'Total: $6,300.00')
            && str_contains($texto, 'paga con $7,000.00, llevar $700.00 de cambio')
            && str_contains($texto, 'Notas: Llamar al llegar')
            && str_contains($texto, route('admin.pedidos.show', $pedido));
    });
});

test('el aviso de un pedido para recoger lo dice y no lleva mapa ni flete', function () {
    configurarTelegram();
    telegramResponde();
    $pedido = Pedido::factory()->conProductos([$this->block->id => 1])->create();

    AvisarPedidoTelegram::dispatchSync($pedido);

    Http::assertSent(fn (Request $r) => str_contains($r['text'], 'Recoge en planta')
        && str_contains($r['text'], 'Efectivo, al recoger')
        && ! str_contains($r['text'], 'google.com/maps')
        && ! str_contains($r['text'], 'Flete'));
});

test('lo que escribe el cliente se escapa para no romper el HTML de Telegram', function () {
    configurarTelegram();
    telegramResponde();
    $pedido = Pedido::factory()->conProductos([$this->block->id => 1])
        ->create(['nombre_cliente' => 'Ana & <b>Luis</b>', 'notas' => '<a href="x">clic</a>']);

    AvisarPedidoTelegram::dispatchSync($pedido);

    Http::assertSent(fn (Request $r) => str_contains($r['text'], 'Ana &amp; &lt;b&gt;Luis&lt;/b&gt;')
        && str_contains($r['text'], '&lt;a href=&quot;x&quot;&gt;clic&lt;/a&gt;'));
});

test('el aviso va en cola con 3 intentos', function () {
    $job = new AvisarPedidoTelegram(Pedido::factory()->create());

    expect($job)->toBeInstanceOf(ShouldQueue::class)
        ->and($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([10, 30]);
});

test('si quitaron Telegram del .env el aviso que ya estaba en cola no se manda', function () {
    telegramResponde();

    AvisarPedidoTelegram::dispatchSync(Pedido::factory()->conProductos([$this->block->id => 1])->create());

    Http::assertNothingSent();
});

/* ---------- Reporte de ventas ---------- */

test('el reporte llega como PDF con el resumen en el texto', function () {
    // Dado: un pedido de $4,000 y un cancelado hoy
    configurarTelegram();
    telegramResponde();
    Pedido::factory()->conProductos([$this->block->id => 2])->create(['created_at' => '2026-11-18 10:00']);
    Pedido::factory()->estado('cancelado')->conProductos([$this->block->id => 1])->create(['created_at' => '2026-11-18 11:00']);

    // Cuando
    EnviarReporteTelegram::dispatchSync('dia', today());

    // Entonces
    Http::assertSent(function (Request $r) {
        $partes = collect($r->data())->keyBy('name');
        $resumen = $partes['caption']['contents'];

        return str_ends_with($r->url(), '/sendDocument')
            && $partes['document']['filename'] === 'reporte-ventas-dia-2026-11-18.pdf'
            && str_starts_with($partes['document']['contents'], '%PDF')
            && str_contains($resumen, 'Día: miércoles 18 de noviembre de 2026')
            && str_contains($resumen, 'Total vendido: <b>$4,000.00</b>')
            && str_contains($resumen, 'Pedidos: 1 (0 a domicilio)')
            && str_contains($resumen, 'Cancelados: 1 (no suman)');
    });
});

test('el reporte sin pedidos lo dice', function () {
    configurarTelegram();
    telegramResponde();

    EnviarReporteTelegram::dispatchSync('semana', today());

    Http::assertSent(fn (Request $r) => str_contains(collect($r->data())->keyBy('name')['caption']['contents'], 'No hubo pedidos en este periodo.'));
});

test('el resumen diario manda el reporte a Telegram además del correo', function () {
    // Dado
    Mail::fake();
    Queue::fake();
    configurarTelegram();
    User::factory()->admin()->create();

    // Cuando / Entonces
    $this->artisan('ventas:resumen-diario', ['--fecha' => '2026-11-17'])
        ->expectsOutputToContain('enviado a 1 administrador(es)')
        ->expectsOutput('Reporte del 17/11/2026 enviado a Telegram.')
        ->assertSuccessful();
    Queue::assertPushed(EnviarReporteTelegram::class, fn ($job) => $job->periodo === 'dia'
        && $job->fecha->format('Y-m-d') === '2026-11-17');
});

test('el resumen diario manda Telegram aunque no haya administradores', function () {
    Mail::fake();
    Queue::fake();
    configurarTelegram();

    $this->artisan('ventas:resumen-diario')
        ->expectsOutput('No hay administradores a quién mandar el resumen.')
        ->expectsOutput('Reporte del 18/11/2026 enviado a Telegram.')
        ->assertSuccessful();
    Queue::assertPushed(EnviarReporteTelegram::class);
});

test('sin Telegram configurado el resumen diario solo manda el correo', function () {
    Mail::fake();
    Queue::fake();
    User::factory()->admin()->create();

    $this->artisan('ventas:resumen-diario')
        ->doesntExpectOutputToContain('Telegram')
        ->assertSuccessful();
    Queue::assertNotPushed(EnviarReporteTelegram::class);
});
