<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Historial de compras del cliente con cuenta (rutas con middleware auth).
 */
class MisPedidosController extends Controller
{
    public function index(Request $request): View
    {
        // Solo los pedidos de su cuenta, del más reciente al más viejo.
        // with('productos'): eager loading, trae los productos de toda la página en una sola consulta
        // (sin esto serían 1 consulta por pedido al armar el resumen; se ve en Debugbar).
        $pedidos = $request->user()->pedidos()
            ->with('productos')
            ->latest()
            ->paginate(10);

        return view('tienda.mis-pedidos', ['pedidos' => $pedidos]);
    }

    public function show(Pedido $pedido): View
    {
        // PedidoPolicy@view: si el pedido es de otra persona, responde 403
        Gate::authorize('view', $pedido);

        $pedido->load('productos', 'sucursal');

        // Se reutiliza la página de confirmación: muestra exactamente lo mismo
        return view('tienda.confirmacion', ['pedido' => $pedido]);
    }
}
