<?php

use App\Jobs\EnviarReporteTelegram;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\ReporteVentas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Queue;

/*
| Página de reportes del panel (ReporteVentasController): ver, descargar en PDF y mandar a Telegram.
| "Hoy" es el miércoles 18/11/2026. Los cálculos se prueban en PanelVentasTest.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00'));

    Sucursal::factory()->create();
    $this->block = Producto::factory()->create(['nombre' => 'Block hueco', 'precio' => 10]);
    $this->admin = User::factory()->admin()->create();

    Pedido::factory()->conProductos([$this->block->id => 20])->create(['created_at' => '2026-11-18 09:00', 'nombre_cliente' => 'Cliente de hoy']);
    Pedido::factory()->conProductos([$this->block->id => 30])->create(['created_at' => '2026-11-16 09:00', 'nombre_cliente' => 'Cliente del lunes']);
    Pedido::factory()->conProductos([$this->block->id => 50])->create(['created_at' => '2026-11-03 09:00', 'nombre_cliente' => 'Cliente del 3']);
});

/* ---------- Ver el reporte ---------- */

test('sin parámetros muestra el reporte de hoy', function () {
    $this->actingAs($this->admin)->get(route('admin.reportes.index'))
        ->assertOk()
        ->assertSee('miércoles 18 de noviembre de 2026')
        ->assertSee('$200.00')
        ->assertSee('Cliente de hoy')
        ->assertDontSee('Cliente del lunes')
        ->assertDontSee('Ventas por día');
});

test('muestra el reporte de la semana y del mes con sus ventas por día', function (string $periodo, string $fecha, string $titulo, string $total, string $cliente) {
    $this->actingAs($this->admin)->get(route('admin.reportes.index', ['periodo' => $periodo, 'fecha' => $fecha]))
        ->assertOk()
        ->assertSee($titulo)
        ->assertSee($total)
        ->assertSee($cliente)
        ->assertSee('Ventas por día')
        ->assertSee('value="'.$fecha.'"', false);
})->with([
    'semana' => ['semana', '2026-11-17', 'del 16/11 al 22/11/2026', '$500.00', 'Cliente del lunes'],
    'mes' => ['mes', '2026-11-05', 'noviembre de 2026', '$1,000.00', 'Cliente del 3'],
]);

test('un periodo sin pedidos lo dice', function () {
    $this->actingAs($this->admin)->get(route('admin.reportes.index', ['fecha' => '2026-11-17']))
        ->assertOk()
        ->assertSee('No hubo pedidos en este periodo.');
});

test('con datos inválidos regresa a los reportes de hoy con el error', function (array $datos, string $campo, string $mensaje) {
    $this->actingAs($this->admin)->get(route('admin.reportes.index', $datos))
        ->assertRedirect(route('admin.reportes.index'))
        ->assertSessionHasErrors([$campo => $mensaje]);
})->with([
    'periodo que no existe' => [['periodo' => 'anio'], 'periodo', 'El periodo debe ser día, semana o mes.'],
    'fecha con otro formato' => [['fecha' => '18/11/2026'], 'fecha', 'La fecha no es válida.'],
    'texto' => [['fecha' => 'hoy'], 'fecha', 'La fecha no es válida.'],
    'fecha futura' => [['fecha' => '2026-11-19'], 'fecha', 'La fecha no puede ser después de hoy.'],
]);

test('la página de reportes no hace consultas de más (N+1)', function () {
    Model::preventLazyLoading();

    $this->actingAs($this->admin)->get(route('admin.reportes.index', ['periodo' => 'mes']))->assertOk();
});

test('el menú del panel lleva a los reportes', function () {
    $this->actingAs($this->admin)->get(route('admin.inicio'))
        ->assertSee('href="'.route('admin.reportes.index').'"', false);
});

/* ---------- PDF ---------- */

test('descarga el reporte en PDF con el nombre del periodo', function (array $datos, string $archivo) {
    // Cuando
    $respuesta = $this->actingAs($this->admin)->get(route('admin.reportes.pdf', $datos));

    // Entonces: es un PDF de verdad (empieza con %PDF) y se descarga con su nombre
    $respuesta->assertOk()->assertDownload($archivo);
    expect($respuesta->headers->get('content-type'))->toBe('application/pdf')
        ->and($respuesta->getContent())->toStartWith('%PDF');
})->with([
    'hoy' => [[], 'reporte-ventas-dia-2026-11-18.pdf'],
    'semana' => [['periodo' => 'semana', 'fecha' => '2026-11-18'], 'reporte-ventas-semana-2026-11-16.pdf'],
    'mes' => [['periodo' => 'mes', 'fecha' => '2026-11-05'], 'reporte-ventas-mes-2026-11.pdf'],
]);

test('el PDF no se genera con datos inválidos', function () {
    $this->actingAs($this->admin)->get(route('admin.reportes.pdf', ['periodo' => 'anio']))
        ->assertRedirect(route('admin.reportes.index'))
        ->assertSessionHasErrors('periodo');
});

test('la vista del PDF trae el resumen, las ventas por día, el material y los pedidos', function () {
    // Se revisa el HTML que se convierte en PDF (el PDF ya armado viene comprimido)
    $html = view('pdf.reporte-ventas', ['reporte' => ReporteVentas::del('semana', today())])->render();

    expect($html)->toContain('Semana: del 16/11 al 22/11/2026')
        ->toContain('$500.00')
        ->toContain('Lunes 16/11/2026')
        ->toContain('Block hueco')
        ->toContain('Cliente del lunes');
});

test('el PDF del reporte es interno: sin logo ni colores de la marca', function () {
    $html = view('pdf.reporte-ventas', ['reporte' => ReporteVentas::del('dia', today())])->render();

    // Naranja #e0701b y amarillo #f5c12e son de lo que ve el cliente (ticket, tienda)
    expect($html)->not->toContain('#e0701b')
        ->not->toContain('#f5c12e')
        ->not->toContain('<img');
});

/* ---------- Enviar a Telegram ---------- */

test('el botón de Telegram solo aparece si el bot está configurado', function () {
    $this->actingAs($this->admin)->get(route('admin.reportes.index'))->assertDontSee('Enviar a Telegram');

    config(['services.telegram.token' => 'TOKEN', 'services.telegram.chat_id' => '123']);

    $this->actingAs($this->admin)->get(route('admin.reportes.index'))->assertSee('Enviar a Telegram');
});

test('el botón manda a la cola el reporte que se está viendo', function () {
    // Dado
    Queue::fake();
    config(['services.telegram.token' => 'TOKEN', 'services.telegram.chat_id' => '123']);
    $datos = ['periodo' => 'mes', 'fecha' => '2026-11-10'];

    // Cuando
    $respuesta = $this->actingAs($this->admin)->post(route('admin.reportes.telegram'), $datos);

    // Entonces: regresa al mismo reporte con el aviso de éxito
    $respuesta->assertRedirect(route('admin.reportes.index', $datos))
        ->assertSessionHas('exito', 'El reporte se está enviando a Telegram. Llegará en unos segundos.');
    Queue::assertPushed(EnviarReporteTelegram::class, fn ($job) => $job->periodo === 'mes'
        && $job->fecha->format('Y-m-d') === '2026-11-10');
});

test('sin Telegram configurado el botón avisa y no manda nada', function () {
    Queue::fake();

    $this->actingAs($this->admin)->post(route('admin.reportes.telegram'), ['periodo' => 'dia', 'fecha' => '2026-11-18'])
        ->assertSessionHas('error');
    Queue::assertNothingPushed();
});

test('el envío a Telegram valida el periodo', function () {
    Queue::fake();
    config(['services.telegram.token' => 'TOKEN', 'services.telegram.chat_id' => '123']);

    $this->actingAs($this->admin)->post(route('admin.reportes.telegram'), ['periodo' => 'anio'])
        ->assertRedirect(route('admin.reportes.index'))
        ->assertSessionHasErrors('periodo');
    Queue::assertNothingPushed();
});

/* ---------- Permisos ---------- */

test('un cliente no puede ver, descargar ni enviar reportes', function (string $metodo, string $ruta) {
    $this->actingAs(User::factory()->create())->{$metodo}(route($ruta))->assertForbidden();
})->with([
    'ver' => ['get', 'admin.reportes.index'],
    'descargar' => ['get', 'admin.reportes.pdf'],
    'enviar' => ['post', 'admin.reportes.telegram'],
]);

test('un invitado es mandado al login', function (string $metodo, string $ruta) {
    $this->{$metodo}(route($ruta))->assertRedirect(route('login'));
})->with([
    'ver' => ['get', 'admin.reportes.index'],
    'descargar' => ['get', 'admin.reportes.pdf'],
    'enviar' => ['post', 'admin.reportes.telegram'],
]);
