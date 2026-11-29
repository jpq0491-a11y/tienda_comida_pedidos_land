<?php

namespace App\Http\Controllers;

use App\Models\Pedido;
use App\Services\AvisosPedido;
use App\Services\MercadoPago;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Pago en línea con Mercado Pago (Checkout Pro):
 * 1. iniciar: crea el cobro y manda al cliente a la página de pago de Mercado Pago.
 * 2. regreso: Mercado Pago regresa al cliente aquí; se consulta el pago a su API y, si se aprobó,
 *    el pedido queda pagado y salen los correos.
 *
 * Las rutas usan el folio, igual que la confirmación: el invitado también puede pagar,
 * y el folio es aleatorio, así que no se puede adivinar el de otro pedido.
 */
class PagoController extends Controller
{
    public function iniciar(Pedido $pedido, MercadoPago $mercadoPago): RedirectResponse
    {
        // Pedido en efectivo o ya pagado: no hay nada que cobrar
        if (! $pedido->espera_pago) {
            return redirect()->route('pedido.confirmacion', $pedido);
        }

        try {
            $urlDePago = $mercadoPago->crearPago($pedido);
        } catch (Throwable $error) {
            // Mercado Pago no respondió o el token está mal: se registra y el cliente puede reintentar
            report($error);

            return redirect()->route('pedido.confirmacion', $pedido)
                ->with('error', 'No pudimos conectar con Mercado Pago. Intenta pagar de nuevo en unos minutos.');
        }

        // away(): redirección a otro sitio (Mercado Pago), fuera de la tienda
        return redirect()->away($urlDePago);
    }

    /**
     * Mercado Pago agrega a la URL datos como ?payment_id=123&status=approved&external_reference=CB-...
     * Solo se usa payment_id para preguntarle a su API: status se podría escribir a mano.
     */
    public function regreso(Request $request, Pedido $pedido, MercadoPago $mercadoPago, AvisosPedido $avisos): RedirectResponse
    {
        $confirmacion = redirect()->route('pedido.confirmacion', $pedido);

        // Si recarga la página después de pagar, no se vuelve a consultar ni se mandan otra vez los correos
        if (! $pedido->espera_pago) {
            return $confirmacion;
        }

        // Si el cliente regresó sin pagar, Mercado Pago no manda payment_id (o manda el texto "null")
        $pagoId = $request->query('payment_id');
        if (blank($pagoId) || $pagoId === 'null' || ! ctype_digit((string) $pagoId)) {
            return $confirmacion->with('error', 'No se completó el pago. Puedes intentarlo de nuevo con "Pagar ahora".');
        }

        try {
            $pago = $mercadoPago->consultarPago($pagoId);
        } catch (Throwable $error) {
            report($error);

            return $confirmacion->with('error', 'No pudimos revisar tu pago con Mercado Pago. Recarga la página en unos minutos.');
        }

        // El pago debe ser de este pedido y por su total. Si no, alguien cambió el payment_id de la URL
        if ($pago['folio'] !== $pedido->folio || abs($pago['monto'] - (float) $pedido->total) > 0.009) {
            return $confirmacion->with('error', 'Ese pago no corresponde a este pedido.');
        }

        if ($pago['estado'] !== 'approved') {
            return $confirmacion->with('error', 'Mercado Pago no aprobó el pago. Puedes intentarlo de nuevo con otra tarjeta.');
        }

        $pedido->update(['pago_id' => $pagoId, 'pagado_at' => now()]);
        $avisos->enviar($pedido);

        return $confirmacion->with('exito', '¡Pago aprobado! Recibimos tu pedido. Guarda tu folio por si necesitas consultarlo.');
    }
}
