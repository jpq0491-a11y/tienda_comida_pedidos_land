<?php

namespace App\Mail;

use App\Models\Pedido;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Confirmación al cliente con cuenta de que recibimos su pedido.
 * Se envía al confirmar el checkout (CheckoutController@store), al correo de su cuenta.
 * El invitado no la recibe: no da correo. El admin recibe aparte su aviso (PedidoNuevo).
 *
 * Va en cola igual que PedidoNuevo (ShouldQueue): lo envía `php artisan queue:work`.
 */
class PedidoConfirmado extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    // Mismos reintentos que PedidoNuevo: a los 10 y a los 30 segundos si el servidor de correo falla
    public $tries = 3;

    public $backoff = [10, 30];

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
