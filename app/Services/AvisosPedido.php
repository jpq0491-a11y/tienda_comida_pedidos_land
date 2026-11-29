<?php

namespace App\Services;

use App\Mail\PedidoConfirmado;
use App\Mail\PedidoNuevo;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Correos que salen cuando un pedido queda listo: el aviso a los administradores y la confirmación
 * al cliente con cuenta. Estaba en CheckoutController; se movió aquí porque ahora hay dos momentos:
 * - Pago en efectivo: al confirmar el checkout (CheckoutController@store).
 * - Mercado Pago: hasta que se aprueba el pago (PagoController@regreso), para no avisar de pedidos sin pagar.
 *
 * Los dos correos van en cola (ShouldQueue). Si ni siquiera se pueden guardar en la cola, el pedido ya está
 * guardado: se registra el error en storage/logs/laravel.log y el cliente sigue sin ver nada raro.
 */
class AvisosPedido
{
    public function enviar(Pedido $pedido): void
    {
        $this->avisarAdministradores($pedido);
        $this->confirmarAlCliente($pedido);
    }

    private function avisarAdministradores(Pedido $pedido): void
    {
        $correos = User::where('rol', 'admin')->pluck('email');

        if ($correos->isEmpty()) {
            return;
        }

        try {
            Mail::to($correos)->send(new PedidoNuevo($pedido));
        } catch (Throwable $error) {
            report($error);
        }
    }

    /**
     * El invitado no da correo, así que no recibe nada.
     *
     * later(): sale 5 segundos después del aviso al admin. Mailtrap gratis rechaza dos correos
     * en el mismo segundo ("Too many emails per second"); con la espera no chocan.
     */
    private function confirmarAlCliente(Pedido $pedido): void
    {
        if ($pedido->user === null) {
            return;
        }

        try {
            Mail::to($pedido->user)->later(now()->addSeconds(5), new PedidoConfirmado($pedido));
        } catch (Throwable $error) {
            report($error);
        }
    }
}
