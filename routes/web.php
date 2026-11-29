<?php

use App\Http\Controllers\CarritoController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\InicioController;
use App\Http\Controllers\MisPedidosController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\ProductoController;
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
// Pago con Mercado Pago: ir a su página de pago y regresar de ella (también para invitados)
Route::get('/pedido/{pedido:folio}/pago', [PagoController::class, 'iniciar'])->name('pago.iniciar');
Route::get('/pedido/{pedido:folio}/pago/regreso', [PagoController::class, 'regreso'])->name('pago.regreso');

// Historial del cliente con cuenta: sin sesión, el middleware auth lo manda al login
// y después de entrar regresa aquí (redirect()->intended en LoginResponse)
Route::middleware('auth')->group(function () {
    Route::get('/mis-pedidos', [MisPedidosController::class, 'index'])->name('mis-pedidos.index');
    Route::get('/mis-pedidos/{pedido}', [MisPedidosController::class, 'show'])->name('mis-pedidos.show');

    // Ticket en PDF: lo descargan el dueño del pedido y el admin (el controlador revisa PedidoPolicy)
    Route::get('/pedido/{pedido:folio}/ticket', TicketPedidoController::class)->name('pedido.ticket');
});

// Panel de administración: requiere sesión iniciada y pasar el Gate 'administrar'
Route::middleware(['auth', 'can:administrar'])->prefix('admin')->name('admin.')->group(function () {
    Route::view('/', 'admin.inicio')->name('inicio');
    Route::resource('categorias', CategoriaController::class)->except('show');
    // CRUD completo (con show), como pide la rúbrica
    Route::resource('productos', ProductoController::class);

    // Panel de pedidos: el admin no crea ni borra pedidos, solo los consulta y cambia su estado (update)
    Route::resource('pedidos', PedidoController::class)->only(['index', 'show', 'update']);

    // Clientes con cuenta y su historial: solo consulta
    Route::resource('clientes', ClienteController::class)->only(['index', 'show']);
});

require __DIR__.'/settings.php';
