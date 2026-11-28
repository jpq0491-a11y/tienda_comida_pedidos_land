<?php

namespace App\Mail;

use App\Models\Pedido;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Confirmación al cliente con cuenta de que recibimos su pedido.
 * Se envía al confirmar el checkout (CheckoutController@store), al correo de su cuenta.
 * El invitado no la recibe: no da correo. El admin recibe aparte su aviso (PedidoNuevo).
 */
class PedidoConfirmado extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Las propiedades públicas llegan solas a la vista del correo: ahí se usa $pedido.
     */
    public function __construct(public Pedido $pedido)
    {
        //
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Recibimos tu pedido {$this->pedido->folio}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'correos.pedido-confirmado',
        );
    }
}
