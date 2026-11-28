<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePedidoRequest;
use App\Models\Pedido;

// Pedidos del panel de administración (el cliente crea sus pedidos en CheckoutController)
class PedidoController extends Controller
{
    public function index()
    {
        // with('sucursal') trae las sucursales en una sola consulta (sin N+1) y
        // withCount('detalles') agrega detalles_count con un COUNT en la misma consulta del pedido.
        // Los pendientes van del más viejo al más nuevo: el primero en llegar es el primero en atenderse.
        $pendientes = Pedido::pendientes()
            ->with('sucursal')
            ->withCount('detalles')
            ->oldest()
            ->get();

        // Los realizados crecen sin límite: se paginan, del más reciente al más viejo
        $realizados = Pedido::realizados()
            ->with('sucursal')
            ->withCount('detalles')
            ->latest()
            ->paginate(15);

        return view('admin.pedidos.index', compact('pendientes', 'realizados'));
    }

    public function show(Pedido $pedido)
    {
        // load() trae la sucursal, los productos (con cantidad, precio y subtotal de la pivote)
        // y la cuenta del cliente (null si fue invitado) del pedido que ya se buscó por la ruta
        $pedido->load(['sucursal', 'productos', 'user']);

        return view('admin.pedidos.detalle', compact('pedido'));
    }

    public function update(UpdatePedidoRequest $request, Pedido $pedido)
    {
        // validated() solo trae 'estado': aunque manden otros campos (total, teléfono...) no se guardan
        $pedido->update($request->validated());

        return redirect()->route('admin.pedidos.show', $pedido)
            ->with('exito', 'El pedido '.$pedido->folio.' ahora está '.str_replace('_', ' ', $pedido->estado).'.');
    }
}
