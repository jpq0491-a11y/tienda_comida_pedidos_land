{{-- Correo en Markdown para el cliente con cuenta (el del admin es correos/pedido-nuevo) --}}
<x-mail::message>
# ¡Gracias por tu pedido, {{ $pedido->nombre_cliente }}!

Recibimos tu pedido y ya lo estamos revisando.

**Folio:** {{ $pedido->folio }}<br>
**Fecha:** {{ $pedido->created_at->format('d/m/Y H:i') }}<br>
@if ($pedido->tipo_entrega === 'domicilio')
**Entrega:** A domicilio en {{ $pedido->direccion_completa }}<br>
@else
**Entrega:** Recoger en {{ $pedido->sucursal->nombre }}, {{ $pedido->sucursal->direccion }}<br>
@endif
@if ($pedido->metodo_pago === 'mercado_pago')
**Pago:** Pagado con Mercado Pago
@elseif ($pedido->tipo_entrega === 'domicilio')
**Pago:** Efectivo al recibir, {{ $pedido->cambio !== null ? 'pagas con $'.number_format($pedido->paga_con, 2).' (tu cambio: $'.number_format($pedido->cambio, 2).')' : 'con el monto exacto' }}
@else
**Pago:** Efectivo al recoger
@endif

{{-- Las tablas Markdown no deben llevar sangría o se muestran como texto --}}
<x-mail::table>
| Producto | Cantidad | Subtotal |
|:---------|:--------:|---------:|
@foreach ($pedido->productos as $producto)
| {{ $producto->nombre }} | {{ $producto->pivot->cantidad }} | ${{ number_format($producto->pivot->subtotal, 2) }} |
@endforeach
@if ($pedido->costo_envio > 0)
| Flete | | ${{ number_format($pedido->costo_envio, 2) }} |
@endif
| **Total** | | **${{ number_format($pedido->total, 2) }}** |
</x-mail::table>

@if ($pedido->notas)
<x-mail::panel>
**Tus notas:** {{ $pedido->notas }}
</x-mail::panel>
@endif

{{-- Lleva al detalle en Mis pedidos (pide iniciar sesión; PedidoPolicy revisa que sea suyo) --}}
<x-mail::button :url="route('mis-pedidos.show', $pedido)" color="success">
Ver mi pedido
</x-mail::button>

¿Dudas? Llama a {{ $pedido->sucursal->nombre }}: {{ $pedido->sucursal->telefono }}

{{ config('app.name') }}
</x-mail::message>
