<?php

namespace App\Mail;

use App\Models\Pedido;
use App\Services\ReporteVentas;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Resumen de ventas de un día para los administradores.
 * Lo manda el comando ventas:resumen-diario (app/Console/Commands/ResumenVentasDiario.php),
 * que el Scheduler corre todos los días a las 22:00.
 *
 * Va en cola como PedidoNuevo: SerializesModels guarda solo los ids de los pedidos
 * y el worker los vuelve a buscar al enviarlo.
 */
class ResumenVentas extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = [10, 30];

    /**
     * @param  Collection<int, Pedido>  $pedidos  todos los pedidos del día, incluidos los cancelados
     */
    public function __construct(public CarbonImmutable $fecha, public Collection $pedidos)
    {
        //
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Resumen de ventas del '.$this->fecha->format('d/m/Y')
                .': $'.number_format($this->reporte()->totalVendido(), 2),
        );
    }

    /**
     * Las cuentas las hace ReporteVentas (la misma clase que usa el panel) y se pasan a la vista con "with".
     * Los cancelados no suman a las ventas: solo se cuentan.
     */
    public function content(): Content
    {
        $reporte = $this->reporte();

        return new Content(
            markdown: 'correos.resumen-ventas',
            with: [
                'vendidos' => $reporte->vendidos(),
                'cancelados' => $reporte->cancelados(),
                'totalVendido' => $reporte->totalVendido(),
                'totalFlete' => $reporte->totalFlete(),
                'aDomicilio' => $reporte->aDomicilio(),
                'productos' => $reporte->productos(),
            ],
        );
    }

    private function reporte(): ReporteVentas
    {
        // Los pedidos ya vienen del comando: aquí no se vuelve a consultar la base de datos
        [$desde, $hasta] = ReporteVentas::rango('dia', $this->fecha);

        return new ReporteVentas('dia', $desde, $hasta, $this->pedidos);
    }
}
