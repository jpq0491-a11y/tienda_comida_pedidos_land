<?php

namespace App\Mail;

use App\Models\Pedido;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection as ColeccionSimple;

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
                .': $'.number_format($this->vendidos()->sum('total'), 2),
        );
    }

    /**
     * Las cuentas se hacen aquí y se pasan a la vista con "with".
     * Los cancelados no suman a las ventas: solo se cuentan.
     */
    public function content(): Content
    {
        $vendidos = $this->vendidos();

        return new Content(
            markdown: 'correos.resumen-ventas',
            with: [
                'vendidos' => $vendidos,
                'cancelados' => $this->pedidos->where('estado', 'cancelado')->count(),
                'totalVendido' => $vendidos->sum('total'),
                'totalFlete' => $vendidos->sum('costo_envio'),
                'aDomicilio' => $vendidos->where('tipo_entrega', 'domicilio')->count(),
                'productos' => $this->productosVendidos($vendidos),
            ],
        );
    }

    private function vendidos(): Collection
    {
        return $this->pedidos->where('estado', '!=', 'cancelado');
    }

    /**
     * Cada producto con la cantidad e importe vendidos en el día, de mayor a menor importe.
     * Se arma con los datos guardados en el pedido (pivot), no con el precio actual del producto.
     *
     * @return ColeccionSimple<int, array{nombre: string, unidad: string, cantidad: int, importe: float}>
     */
    private function productosVendidos(Collection $vendidos): ColeccionSimple
    {
        return $vendidos->flatMap->productos
            ->groupBy('id')
            ->map(fn ($renglones) => [
                'nombre' => $renglones->first()->nombre,
                'unidad' => $renglones->first()->unidad_texto,
                'cantidad' => $renglones->sum('pivot.cantidad'),
                'importe' => $renglones->sum('pivot.subtotal'),
            ])
            ->sortByDesc('importe')
            ->values();
    }
}
