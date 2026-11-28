<?php

namespace App\Http\Controllers;

use App\Models\User;

// Clientes con cuenta en el panel de administración (solo consulta: el admin no crea ni edita cuentas)
class ClienteController extends Controller
{
    public function index()
    {
        // withCount('pedidos') agrega pedidos_count y withSum('pedidos', 'total') agrega pedidos_sum_total,
        // los dos con subconsultas dentro de la misma consulta de usuarios (sin N+1)
        $clientes = User::where('rol', 'cliente')
            ->withCount('pedidos')
            ->withSum('pedidos', 'total')
            ->orderBy('name')
            ->paginate(15);

        return view('admin.clientes.index', compact('clientes'));
    }

    // La ruta es clientes/{cliente}: Laravel busca el User por id porque el parámetro se llama $cliente
    public function show(User $cliente)
    {
        // Los admins también son User, pero esta sección es solo de clientes
        abort_unless($cliente->rol === 'cliente', 404);

        // Mismo eager loading que la lista de pedidos: se reutiliza su tabla (admin.pedidos._tabla)
        $pedidos = $cliente->pedidos()
            ->with('sucursal')
            ->withCount('detalles')
            ->latest()
            ->paginate(15);

        // Totales de todos sus pedidos (no solo de la página actual)
        $totalGastado = $cliente->pedidos()->sum('total');

        return view('admin.clientes.detalle', compact('cliente', 'pedidos', 'totalGastado'));
    }
}
