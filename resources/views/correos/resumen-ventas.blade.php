{{-- Resumen diario para el admin. Las cuentas vienen de ResumenVentas::content() --}}
<x-mail::message>
# Resumen de ventas del {{ $fecha->format('d/m/Y') }}

@if ($vendidos->isEmpty())
Hoy no hubo pedidos.
@else
**Pedidos:** {{ $vendidos->count() }} ({{ $aDomicilio }} a domicilio, {{ $vendidos->count() - $aDomicilio }} para recoger en planta)<br>
**Total vendido:** ${{ number_format($totalVendido, 2) }}<br>
**De eso, flete:** ${{ number_format($totalFlete, 2) }}
@endif
@if ($cancelados > 0)
<br>**Cancelados:** {{ $cancelados }} (no se suman al total)
@endif

@if ($vendidos->isNotEmpty())
## Pedidos del día

{{-- Las tablas Markdown no deben llevar sangría o se muestran como texto --}}
<x-mail::table>
| Folio | Hora | Cliente | Entrega | Estado | Total |
|:------|:----:|:--------|:--------|:-------|------:|
@foreach ($vendidos as $pedido)
| {{ $pedido->folio }} | {{ $pedido->created_at->format('H:i') }} | {{ $pedido->nombre_cliente }} | {{ $pedido->tipo_entrega === 'domicilio' ? 'Domicilio' : 'Recoger' }} | {{ ucfirst(str_replace('_', ' ', $pedido->estado)) }} | ${{ number_format($pedido->total, 2) }} |
@endforeach
</x-mail::table>

## Material vendido

<x-mail::table>
| Producto | Cantidad | Unidad | Importe |
|:---------|---------:|:-------|--------:|
@foreach ($productos as $producto)
| {{ $producto['nombre'] }} | {{ number_format($producto['cantidad']) }} | {{ $producto['unidad'] }} | ${{ number_format($producto['importe'], 2) }} |
@endforeach
</x-mail::table>
@endif

<x-mail::button :url="route('admin.pedidos.index')" color="success">
Ver pedidos en el panel
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
