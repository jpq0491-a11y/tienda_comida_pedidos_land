{{-- Reporte de ventas en PDF (ReporteVentas::pdf()). Es un documento interno: va sin color (negro y grises)
     para imprimirse bien en cualquier impresora; el diseño con la marca es solo para lo que ve el cliente.
     dompdf solo entiende CSS sencillo, así que nada de Bootstrap ni flexbox; se usan tablas. DejaVu Sans trae acentos y ñ. --}}
@php($periodo = App\Services\ReporteVentas::PERIODOS[$reporte->periodo])
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de ventas · {{ $periodo }} {{ $reporte->titulo() }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #000; }
        h1 { font-size: 20px; margin: 0; }
        h2 { font-size: 13px; margin: 18px 0 6px; border-bottom: 1px solid #ccc; padding-bottom: 3px; }
        .centro { text-align: center; }
        .derecha { text-align: right; }
        .gris { color: #666; }
        .periodo { font-size: 15px; font-weight: bold; margin-top: 8px; }
        table { width: 100%; border-collapse: collapse; }
        .resumen td { width: 25%; border: 1px solid #ddd; padding: 8px; text-align: center; }
        .resumen .cifra { font-size: 16px; font-weight: bold; }
        .lista th { background: #f2f2f2; text-align: left; padding: 5px; }
        .lista td { padding: 5px; border-bottom: 1px solid #eee; }
        .lista .derecha { text-align: right; } /* más específico que ".lista th", que alinea a la izquierda */
        .lista .sin-ventas td { color: #999; }
        .vacio { color: #666; font-style: italic; }
        .pie { margin-top: 24px; font-size: 10px; }
    </style>
</head>
<body>
    <div class="centro">
        <h1>{{ config('app.name') }}</h1>
        <div class="gris">Reporte de ventas</div>
        <div class="periodo">{{ $periodo }}: {{ $reporte->titulo() }}</div>
    </div>

    {{-- Venta = todo pedido que no esté cancelado; los cancelados solo se cuentan --}}
    <h2>Resumen</h2>
    <table class="resumen">
        <tr>
            <td><div class="gris">Total vendido</div><div class="cifra">${{ number_format($reporte->totalVendido(), 2) }}</div></td>
            <td><div class="gris">Pedidos</div><div class="cifra">{{ $reporte->vendidos()->count() }}</div><div class="gris">{{ $reporte->aDomicilio() }} a domicilio</div></td>
            <td><div class="gris">De eso, flete</div><div class="cifra">${{ number_format($reporte->totalFlete(), 2) }}</div></td>
            <td><div class="gris">Cancelados</div><div class="cifra">{{ $reporte->cancelados() }}</div><div class="gris">no suman</div></td>
        </tr>
    </table>

    @if ($reporte->periodo !== 'dia')
        <h2>Ventas por día</h2>
        <table class="lista">
            <tr><th>Día</th><th class="derecha">Pedidos</th><th class="derecha">Total</th></tr>
            @foreach ($reporte->porDia() as $dia)
                <tr @class(['sin-ventas' => $dia['pedidos'] === 0])>
                    <td>{{ ucfirst($dia['fecha']->translatedFormat('l d/m/Y')) }}</td>
                    <td class="derecha">{{ $dia['pedidos'] }}</td>
                    <td class="derecha">${{ number_format($dia['total'], 2) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Material vendido</h2>
    @if ($reporte->productos()->isEmpty())
        <p class="vacio">Sin ventas en este periodo.</p>
    @else
        <table class="lista">
            <tr><th>Producto</th><th class="derecha">Cantidad</th><th>Unidad</th><th class="derecha">Importe</th></tr>
            @foreach ($reporte->productos() as $producto)
                <tr>
                    <td>{{ $producto['nombre'] }}</td>
                    <td class="derecha">{{ number_format($producto['cantidad']) }}</td>
                    <td>{{ $producto['unidad'] }}</td>
                    <td class="derecha">${{ number_format($producto['importe'], 2) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <h2>Pedidos</h2>
    @if ($reporte->vendidos()->isEmpty())
        <p class="vacio">No hubo pedidos en este periodo.</p>
    @else
        <table class="lista">
            <tr><th>Folio</th><th>Fecha</th><th>Cliente</th><th>Entrega</th><th>Estado</th><th class="derecha">Flete</th><th class="derecha">Total</th></tr>
            @foreach ($reporte->vendidos() as $pedido)
                <tr>
                    <td>{{ $pedido->folio }}</td>
                    <td>{{ $pedido->created_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $pedido->nombre_cliente }}</td>
                    <td>{{ $pedido->tipo_entrega === 'domicilio' ? 'Domicilio' : 'Recoger' }}</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $pedido->estado)) }}</td>
                    <td class="derecha">${{ number_format($pedido->costo_envio, 2) }}</td>
                    <td class="derecha">${{ number_format($pedido->total, 2) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <p class="pie gris centro">Generado el {{ now()->format('d/m/Y H:i') }} · {{ config('app.name') }}</p>
</body>
</html>
