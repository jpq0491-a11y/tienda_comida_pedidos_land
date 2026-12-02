<?php

use App\Http\Controllers\AvisoController;
use App\Http\Controllers\CarritoController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\InicioAdminController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\MisPedidosController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ReporteVentasController;
use App\Http\Controllers\TicketPedidoController;
use Illuminate\Support\Facades\Route;

// Landing de la tienda (Blade). Antes era Route::inertia('/', 'Welcome');
// se conserva el nombre 'home' porque el starter kit redirige a esa ruta
Route::get('/', InicioController::class)->name('home');

// Catálogo público agrupado por categoría
Route::get('/catalogo', CatalogoController::class)->name('catalogo');

// Carrito de invitado (se guarda en la sesión)
Route::get('/carrito', [CarritoController::class, 'index'])->name('carrito.index');
Route::post('/carrito/{producto}', [CarritoController::class, 'agregar'])->name('carrito.agregar');
Route::patch('/carrito/{producto}', [CarritoController::class, 'actualizar'])->name('carrito.actualizar');
Route::delete('/carrito/{producto}', [CarritoController::class, 'quitar'])->name('carrito.quitar');

// Checkout: datos del cliente y confirmación del pedido
Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
// {pedido:folio}: Laravel busca el pedido por su folio en lugar del id (404 si no existe)
Route::get('/pedido/{pedido:folio}', [CheckoutController::class, 'confirmacion'])->name('pedido.confirmacion');
// Ticket en PDF: fuera del grupo auth porque el invitado también baja el suyo (desde su misma sesión).
// El permiso lo revisa el controlador con PedidoPolicy: dueño, admin o invitado con el folio en su sesión
Route::get('/pedido/{pedido:folio}/ticket', TicketPedidoController::class)->name('pedido.ticket');

// Historial del cliente con cuenta: sin sesión, el middleware auth lo manda al login
// y después de entrar regresa aquí (redirect()->intended en LoginResponse)
Route::middleware('auth')->group(function () {
    Route::get('/mis-pedidos', [MisPedidosController::class, 'index'])->name('mis-pedidos.index');
    Route::get('/mis-pedidos/{pedido}', [MisPedidosController::class, 'show'])->name('mis-pedidos.show');
});

// Panel de administración: requiere sesión iniciada y pasar el Gate 'administrar'
Route::middleware(['auth', 'can:administrar'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', InicioAdminController::class)->name('inicio');
    // Reportes de ventas por día, semana o mes (?periodo=semana&fecha=2026-11-30)
    Route::get('reportes', [ReporteVentasController::class, 'index'])->name('reportes.index');
    Route::get('reportes/pdf', [ReporteVentasController::class, 'descargar'])->name('reportes.pdf');
    // POST: no muestra nada, hace algo (manda el reporte al chat de Telegram)
    Route::post('reportes/telegram', [ReporteVentasController::class, 'enviarTelegram'])->name('reportes.telegram');
    // Avisos a Telegram: el formulario está en el mismo index; un aviso enviado no se edita ni se borra
    Route::resource('avisos', AvisoController::class)->only(['index', 'store']);
    Route::resource('categorias', CategoriaController::class)->except('show');
    // CRUD completo (con show), como pide la rúbrica
    Route::resource('productos', ProductoController::class);

    // Panel de pedidos: el admin no crea ni borra pedidos, solo los consulta y cambia su estado (update)
    Route::resource('pedidos', PedidoController::class)->only(['index', 'show', 'update']);

    // Clientes con cuenta y su historial: solo consulta
    Route::resource('clientes', ClienteController::class)->only(['index', 'show']);
});

require __DIR__.'/settings.php';
