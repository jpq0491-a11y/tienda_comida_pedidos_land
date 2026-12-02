<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Ticket del pedido en PDF (barryvdh/laravel-dompdf).
 * Lo descargan el cliente dueño del pedido y el admin: la misma regla que ver el pedido (PedidoPolicy@view).
 * El invitado no tiene cuenta, así que no puede descargarlo (la ruta pide sesión).
 */
class TicketPedidoController extends Controller
{
    public function __invoke(Pedido $pedido): Response
    {
        // Si el pedido es de otra persona, responde 403
        Gate::authorize('view', $pedido);

        $pedido->load('productos', 'sucursal');

        // loadView arma el PDF a partir de una vista Blade normal (con CSS sencillo: dompdf no entiende Bootstrap)
        // font_subsetting: incrusta solo las letras usadas de DejaVu Sans (el PDF baja de ~860 KB a decenas de KB)
        return Pdf::loadView('pdf.ticket-pedido', ['pedido' => $pedido])
            ->setPaper('letter')
            ->setOption('enable_font_subsetting', true)
            ->download("ticket-{$pedido->folio}.pdf");
    }
}
