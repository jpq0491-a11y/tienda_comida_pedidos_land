{{-- Ticket del pedido en PDF (TicketPedidoController). Lo descarga el cliente: lleva el logo y los colores
     de la marca (naranja #e0701b, amarillo #f5c12e, gris #2e3236). Los reportes internos van sin color.
     dompdf solo entiende CSS sencillo: nada de Bootstrap ni flexbox, por eso los estilos van aquí y se usan tablas.
     DejaVu Sans viene con dompdf y sí tiene acentos, ñ y el signo ×. --}}
@php
    // El logo va incrustado (data URI): dompdf no tiene que abrir archivos ni salir a internet
    $logo = 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('images/logo-construblock.jpg')));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Ticket {{ $pedido->folio }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 12px; color: #2e3236; }
        h1 { font-size: 24px; margin: 0; color: #e0701b; }
        h2 { font-size: 14px; margin: 18px 0 6px; border-bottom: 2px solid #f5c12e; padding-bottom: 3px; color: #e0701b; }
        .centro { text-align: center; }
        .derecha { text-align: right; }
        .gris { color: #666; }
        table { width: 100%; border-collapse: collapse; }
        .encabezado { border-bottom: 4px solid #e0701b; padding-bottom: 10px; }
        .encabezado td { vertical-align: middle; }
        .encabezado .logo { width: 80px; }
        .encabezado .folio { text-align: right; }
        .folio-numero { font-size: 16px; font-weight: bold; color: #2e3236; }
        .productos th { background: #2e3236; color: #fff; text-align: left; padding: 6px; }
        .productos .derecha { text-align: right; } /* más específico que ".productos th" */
        .productos td { padding: 6px; border-bottom: 1px solid #eee; }
        .total td { font-size: 15px; font-weight: bold; padding-top: 10px; }
        .total .monto { color: #e0701b; }
        .datos td { padding: 3px 0; vertical-align: top; }
        .datos td:first-child { width: 120px; font-weight: bold; }
        .pie { margin-top: 30px; font-size: 11px; border-top: 1px solid #f5c12e; padding-top: 8px; }
    </style>
</head>
<body>
    <table class="encabezado">
        <tr>
            <td class="logo"><img src="{{ $logo }}" alt="" width="70" height="70"></td>
            <td>
                <h1>{{ config('app.name') }}</h1>
                <div class="gris">{{ $pedido->sucursal->nombre }} · {{ $pedido->sucursal->direccion }}</div>
                <div class="gris">Tel. {{ $pedido->sucursal->telefono }}</div>
            </td>
            <td class="folio">
                <div class="folio-numero">Pedido {{ $pedido->folio }}</div>
                <div class="gris">{{ $pedido->created_at->format('d/m/Y H:i') }}</div>
            </td>
        </tr>
    </table>

    <h2>Cliente y entrega</h2>
    <table class="datos">
        <tr><td>Cliente</td><td>{{ $pedido->nombre_cliente }}</td></tr>
        <tr><td>Teléfono</td><td>{{ $pedido->telefono }}</td></tr>
        @if ($pedido->tipo_entrega === 'domicilio')
            <tr><td>Entrega</td><td>A domicilio</td></tr>
            <tr><td>Dirección</td><td>{{ $pedido->direccion_completa }}</td></tr>
            @if ($pedido->referencia)
                <tr><td>Referencia</td><td>{{ $pedido->referencia }}</td></tr>
            @endif
            <tr>
                <td>Pago</td>
                <td>
                    Efectivo al recibir,
                    @if ($pedido->cambio !== null)
                        paga con ${{ number_format($pedido->paga_con, 2) }} (cambio: ${{ number_format($pedido->cambio, 2) }})
                    @else
                        con el monto exacto
                    @endif
                </td>
            </tr>
        @else
            <tr><td>Entrega</td><td>Recoger en planta</td></tr>
            <tr><td>Pago</td><td>Efectivo al recoger</td></tr>
        @endif
        @if ($pedido->notas)
            <tr><td>Notas</td><td>{{ $pedido->notas }}</td></tr>
        @endif
    </table>

    <h2>Productos</h2>
    {{-- Precio y subtotal salen de la tabla pivote: lo que se cobró, aunque el precio cambie después --}}
    <table class="productos">
        <thead>
            <tr>
                <th>Producto</th>
                <th class="derecha">Cantidad</th>
                <th class="derecha">Precio</th>
                <th class="derecha">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($pedido->productos as $producto)
                <tr>
                    <td>{{ $producto->nombre }}</td>
                    <td class="derecha">{{ $producto->pivot->cantidad }}</td>
                    <td class="derecha">${{ number_format($producto->pivot->precio_unitario, 2) }} / {{ $producto->unidad_texto }}</td>
                    <td class="derecha">${{ number_format($producto->pivot->subtotal, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <table class="total">
        @if ($pedido->costo_envio > 0)
            <tr>
                <td class="derecha" style="font-size: 12px; font-weight: normal;">Flete: ${{ number_format($pedido->costo_envio, 2) }}</td>
            </tr>
        @endif
        <tr>
            <td class="derecha">Total: <span class="monto">${{ number_format($pedido->total, 2) }}</span></td>
        </tr>
    </table>

    <p class="pie centro gris">¡Gracias por tu compra! Guarda este ticket por cualquier aclaración.</p>
</body>
</html>
