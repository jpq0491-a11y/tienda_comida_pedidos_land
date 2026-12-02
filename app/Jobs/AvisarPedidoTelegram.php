<?php

namespace App\Jobs;

use App\Models\Pedido;
use App\Services\Telegram;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Avisa al chat de Telegram del negocio que llegó un pedido nuevo.
 * Lo despacha CheckoutController al guardar el pedido.
 *
 * Va en cola (ShouldQueue) igual que los correos: el cliente no espera a que responda Telegram,
 * y si Telegram falla se reintenta 3 veces (a los 10 y a los 30 segundos).
 * Queueable incluye SerializesModels: en la cola solo se guarda el id del pedido.
 */
class AvisarPedidoTelegram implements ShouldQueue
{
    use Queueable;

    public $tries = 3;

    public $backoff = [10, 30];

    public function __construct(public Pedido $pedido)
    {
        //
    }

    public function handle(Telegram $telegram): void
    {
        // Si quitaron el token o el chat del .env después de despachar el aviso, no se manda
        if (! $telegram->configurado()) {
            return;
        }

        $this->pedido->load('productos');

        $telegram->enviarMensaje($this->mensaje());
    }

    /**
     * Mensaje en HTML de Telegram. Todo lo que escribió el cliente pasa por e() para que
     * un "<" en las notas no rompa el formato.
     */
    public function mensaje(): string
    {
        $pedido = $this->pedido;
        $dinero = fn ($cantidad) => '$'.number_format($cantidad, 2);

        $lineas = [
            '🧱 <b>Pedido nuevo '.e($pedido->folio).'</b>',
            $pedido->created_at->format('d/m/Y H:i'),
            '',
            '👤 '.e($pedido->nombre_cliente).' · 📞 '.e($pedido->telefono),
        ];

        if ($pedido->tipo_entrega === 'domicilio') {
            $lineas[] = '🚚 <b>A domicilio</b> ('.number_format($pedido->distancia_km, 1).' km): '.e($pedido->direccion_completa);
            if ($pedido->referencia) {
                $lineas[] = 'Referencia: '.e($pedido->referencia);
            }
            $lineas[] = '📍 <a href="https://www.google.com/maps/search/?api=1&amp;query='
                .$pedido->latitud.','.$pedido->longitud.'">Ver ubicación en el mapa</a>';
        } else {
            $lineas[] = '🏭 <b>Recoge en planta</b>';
        }

        $lineas[] = '';
        $lineas[] = '<b>Productos</b>';
        foreach ($pedido->productos as $producto) {
            $lineas[] = '• '.number_format($producto->pivot->cantidad).' × '.e($producto->nombre)
                .' ('.$producto->unidad_texto.'): '.$dinero($producto->pivot->subtotal);
        }
        if ($pedido->costo_envio > 0) {
            $lineas[] = 'Flete: '.$dinero($pedido->costo_envio);
        }

        $lineas[] = '';
        $lineas[] = '💵 <b>Total: '.$dinero($pedido->total).'</b>';
        $lineas[] = $pedido->cambio !== null
            ? 'Efectivo: paga con '.$dinero($pedido->paga_con).', llevar '.$dinero($pedido->cambio).' de cambio'
            : 'Efectivo'.($pedido->tipo_entrega === 'domicilio' ? ', con el monto exacto' : ', al recoger');

        if ($pedido->notas) {
            $lineas[] = '📝 Notas: '.e($pedido->notas);
        }

        $lineas[] = '';
        $lineas[] = '<a href="'.e(route('admin.pedidos.show', $pedido)).'">Ver pedido en el panel</a>';

        return implode("\n", $lineas);
    }
}
