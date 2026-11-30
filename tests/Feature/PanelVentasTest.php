<?php

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\ReporteVentas;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/*
| Ventas del panel: el cálculo de App\Services\ReporteVentas (día, semana y mes)
| y las tarjetas del inicio del panel (InicioAdminController).
| "Hoy" es el miércoles 18/11/2026: la semana va del lunes 16 al domingo 22.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00'));

    Sucursal::factory()->create();
    $this->block = Producto::factory()->create(['nombre' => 'Block hueco', 'precio' => 10, 'unidad' => 'pieza']);
    $this->grava = Producto::factory()->create(['nombre' => 'Grava', 'precio' => 100, 'unidad' => 'tonelada']);
    $this->admin = User::factory()->admin()->create();
});

// Pedido de bloques a cierta hora; total = cantidad × $10
function pedidoDeBlocks(string $fecha, int $cantidad, string $estado = 'pendiente'): Pedido
{
    return Pedido::factory()->estado($estado)
        ->conProductos([test()->block->id => $cantidad])
        ->create(['created_at' => $fecha]);
}

/* ---------- ReporteVentas: rangos y títulos ---------- */

test('cada periodo abarca el día, la semana de lunes a domingo o el mes', function (string $periodo, string $desde, string $hasta, string $titulo) {
    // Cuando
    $reporte = ReporteVentas::del($periodo, today());

    // Entonces
    expect($reporte->desde->format('Y-m-d H:i:s'))->toBe($desde)
        ->and($reporte->hasta->format('Y-m-d H:i:s'))->toBe($hasta)
        ->and($reporte->titulo())->toBe($titulo);
})->with([
    'día' => ['dia', '2026-11-18 00:00:00', '2026-11-18 23:59:59', 'miércoles 18 de noviembre de 2026'],
    'semana' => ['semana', '2026-11-16 00:00:00', '2026-11-22 23:59:59', 'del 16/11 al 22/11/2026'],
    'mes' => ['mes', '2026-11-01 00:00:00', '2026-11-30 23:59:59', 'noviembre de 2026'],
]);

test('un periodo que no existe lanza un error', function () {
    ReporteVentas::rango('anio', today());
})->throws(InvalidArgumentException::class);

/* ---------- ReporteVentas: qué pedidos cuentan ---------- */

test('los pedidos en el borde de cada periodo caen donde deben', function () {
    // Dado
    pedidoDeBlocks('2026-11-18 23:30', 1);    // hoy en la noche: día, semana y mes
    pedidoDeBlocks('2026-11-16 00:10', 2);    // lunes temprano: semana y mes
    pedidoDeBlocks('2026-11-15 23:50', 4);    // domingo anterior: solo mes
    pedidoDeBlocks('2026-11-01 00:00', 8);    // primer minuto del mes: solo mes
    pedidoDeBlocks('2026-10-31 23:59', 100);  // mes pasado: ninguno

    // Cuando / Entonces: totales de $10 por pieza
    expect(ReporteVentas::del('dia', today())->totalVendido())->toBe(10.0)
        ->and(ReporteVentas::del('semana', today())->totalVendido())->toBe(30.0)
        ->and(ReporteVentas::del('mes', today())->totalVendido())->toBe(150.0);
});

test('los cancelados no suman, solo se cuentan', function () {
    // Dado
    pedidoDeBlocks('2026-11-18 09:00', 10);
    pedidoDeBlocks('2026-11-18 10:00', 50, 'cancelado');
    pedidoDeBlocks('2026-11-18 11:00', 5, 'entregado');

    // Cuando
    $reporte = ReporteVentas::del('dia', today());

    // Entonces
    expect($reporte->totalVendido())->toBe(150.0)
        ->and($reporte->vendidos())->toHaveCount(2)
        ->and($reporte->cancelados())->toBe(1);
});

test('suma el flete y cuenta los pedidos a domicilio', function () {
    // Dado
    Pedido::factory()->domicilio()->conProductos([$this->block->id => 100])->create(['created_at' => '2026-11-18 09:00']);
    Pedido::query()->latest('id')->first()->update(['costo_envio' => 300, 'total' => 1300]);
    pedidoDeBlocks('2026-11-18 10:00', 10);

    // Cuando
    $reporte = ReporteVentas::del('dia', today());

    // Entonces
    expect($reporte->totalVendido())->toBe(1400.0)
        ->and($reporte->totalFlete())->toBe(300.0)
        ->and($reporte->aDomicilio())->toBe(1);
});

test('el material vendido sale de lo guardado en el pedido, de mayor a menor importe', function () {
    // Dado: el precio del block cambia después del pedido
    Pedido::factory()->conProductos([$this->block->id => 30, $this->grava->id => 2])->create(['created_at' => '2026-11-18 09:00']);
    Pedido::factory()->conProductos([$this->block->id => 5])->create(['created_at' => '2026-11-18 10:00']);
    pedidoDeBlocks('2026-11-18 11:00', 1000, 'cancelado');
    $this->block->update(['precio' => 99]);

    // Cuando
    $productos = ReporteVentas::del('dia', today())->productos();

    // Entonces: block 35 × $10 = $350, grava 2 × $100 = $200; el cancelado no cuenta
    expect($productos->all())->toBe([
        ['nombre' => 'Block hueco', 'unidad' => 'pieza', 'cantidad' => 35, 'importe' => 350.0],
        ['nombre' => 'Grava', 'unidad' => 'tonelada', 'cantidad' => 2, 'importe' => 200.0],
    ]);
});

test('las ventas por día incluyen los días sin ventas y terminan hoy', function () {
    // Dado
    pedidoDeBlocks('2026-11-16 09:00', 2);
    pedidoDeBlocks('2026-11-16 18:00', 3);
    pedidoDeBlocks('2026-11-18 09:00', 1);

    // Cuando
    $dias = ReporteVentas::del('semana', today())->porDia();

    // Entonces: lunes 16, martes 17 (sin ventas) y miércoles 18; jueves a domingo todavía no pasan
    expect($dias->keys()->all())->toBe(['2026-11-16', '2026-11-17', '2026-11-18'])
        ->and($dias['2026-11-16']['pedidos'])->toBe(2)
        ->and($dias['2026-11-16']['total'])->toBe(50.0)
        ->and($dias['2026-11-17']['pedidos'])->toBe(0);
});

test('un periodo pasado lista todos sus días', function () {
    expect(ReporteVentas::del('mes', CarbonImmutable::parse('2026-10-05'))->porDia())->toHaveCount(31);
});

test('el nombre del archivo depende del periodo', function (string $periodo, string $archivo) {
    expect(ReporteVentas::del($periodo, today())->nombreArchivo())->toBe($archivo);
})->with([
    'día' => ['dia', 'reporte-ventas-dia-2026-11-18.pdf'],
    'semana (el lunes)' => ['semana', 'reporte-ventas-semana-2026-11-16.pdf'],
    'mes' => ['mes', 'reporte-ventas-mes-2026-11.pdf'],
]);

/* ---------- Inicio del panel ---------- */

test('el inicio muestra las ventas de hoy, la semana y el mes', function () {
    // Dado
    pedidoDeBlocks('2026-11-18 09:00', 15);                 // hoy: $150
    pedidoDeBlocks('2026-11-18 10:00', 7, 'cancelado');
    pedidoDeBlocks('2026-11-16 09:00', 20);                 // semana: +$200
    pedidoDeBlocks('2026-11-02 09:00', 90);                 // mes: +$900

    // Cuando
    $respuesta = $this->actingAs($this->admin)->get(route('admin.inicio'));

    // Entonces
    $respuesta->assertOk()
        ->assertSeeInOrder(['Hoy', 'Miércoles 18 de noviembre de 2026', '$150.00', '1 pedido', '1 cancelado(s)'])
        ->assertSeeInOrder(['Esta semana', 'Del 16/11 al 22/11/2026', '$350.00', '2 pedidos'])
        ->assertSeeInOrder(['Este mes', 'Noviembre de 2026', '$1,250.00', '3 pedidos'])
        ->assertSee(route('admin.reportes.index', ['periodo' => 'mes']), false);
});

test('el inicio muestra lo más vendido del mes', function () {
    Pedido::factory()->conProductos([$this->block->id => 10, $this->grava->id => 3])->create(['created_at' => '2026-11-10 09:00']);

    $this->actingAs($this->admin)->get(route('admin.inicio'))
        ->assertOk()
        ->assertSeeInOrder(['Lo más vendido este mes', 'Grava', '$300.00', 'Block hueco', '$100.00']);
});

test('sin ventas, el inicio lo dice', function () {
    $this->actingAs($this->admin)->get(route('admin.inicio'))
        ->assertOk()
        ->assertSee('$0.00')
        ->assertSee('Todavía no hay ventas este mes.')
        ->assertDontSee('por atender');
});

test('avisa cuántos pedidos hay por atender', function () {
    // Dado: 2 por atender (pendiente y en camino) y 2 ya cerrados
    pedidoDeBlocks('2026-11-18 09:00', 1);
    pedidoDeBlocks('2026-11-10 09:00', 1, 'en_camino');
    pedidoDeBlocks('2026-11-18 09:00', 1, 'entregado');
    pedidoDeBlocks('2026-11-18 09:00', 1, 'cancelado');

    $this->actingAs($this->admin)->get(route('admin.inicio'))
        ->assertOk()
        ->assertSee('Tienes <strong>2</strong> pedidos por atender.', false);
});

test('el inicio no hace consultas de más (N+1)', function () {
    // Dado: varios pedidos con varios productos; cargar una relación de forma perezosa lanzaría un error
    foreach (range(1, 3) as $i) {
        Pedido::factory()->conProductos([$this->block->id => $i, $this->grava->id => 1])->create(['created_at' => '2026-11-18 09:00']);
    }
    Model::preventLazyLoading();

    $this->actingAs($this->admin)->get(route('admin.inicio'))->assertOk();
});

test('el panel tiene el botón para ir a la tienda', function () {
    $this->actingAs($this->admin)->get(route('admin.inicio'))
        ->assertOk()
        ->assertSee('href="'.route('home').'"', false)
        ->assertSee('Ver tienda');
});
