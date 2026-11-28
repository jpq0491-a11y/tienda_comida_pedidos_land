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
 * Aviso al administrador de que llegó un pedido nuevo.
 * Se envía al confirmar el checkout (CheckoutController@store).
 *
 * ShouldQueue: Mail::send() ya no lo manda en ese momento, lo guarda como trabajo en la tabla jobs
 * (QUEUE_CONNECTION=database) y lo envía `php artisan queue:work`. El cliente no espera a que
 * el servidor de correo responda para ver su confirmación.
 * SerializesModels: en la cola se guarda solo el id del pedido; el worker lo vuelve a buscar.
 */
class PedidoNuevo extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    // Si el servidor de correo falla, se reintenta hasta 3 veces: a los 10 y a los 30 segundos.
    // Si las 3 fallan, el trabajo queda en la tabla failed_jobs (php artisan queue:retry all).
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
            subject: "Pedido nuevo {$this->pedido->folio} por \${$this->formatoTotal()}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'correos.pedido-nuevo',
        );
    }

    private function formatoTotal(): string
    {
        return number_format($this->pedido->total, 2);
    }
}
