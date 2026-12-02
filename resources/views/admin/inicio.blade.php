<x-layout-admin titulo="Inicio">
    <x-titulo-pagina titulo="Panel de administración" />
    <p class="text-muted">Bienvenido, {{ auth()->user()->name }}.</p>

    {{-- Aviso de lo que falta por atender (scope pendientes: pendiente, preparando, en camino) --}}
    @if ($porAtender > 0)
        <div class="alert alert-warning d-flex justify-content-between align-items-center">
            <span>
                <i class="bi bi-hourglass-split"></i>
                Tienes <strong>{{ $porAtender }}</strong> {{ $porAtender === 1 ? 'pedido' : 'pedidos' }} por atender.
            </span>
            <a href="{{ route('admin.pedidos.index') }}" class="btn btn-sm btn-warning">Ver pedidos</a>
        </div>
    @endif

    {{-- Ventas de hoy, la semana y el mes. Venta = todo pedido que no esté cancelado (ver ReporteVentas) --}}
    <div class="row g-3 mb-4">
        @foreach ($reportes as $nombre => $reporte)
            <div class="col-md-4">
                <div class="card h-100">
                    <div class="card-body">
                        <h2 class="h6 text-muted text-uppercase mb-1">{{ $nombre }}</h2>
                        <p class="small text-muted mb-2">{{ ucfirst($reporte->titulo()) }}</p>
                        <p class="display-6 fw-semibold mb-3">${{ number_format($reporte->totalVendido(), 2) }}</p>
                        <ul class="list-unstyled small mb-0">
                            <li>
                                <i class="bi bi-receipt"></i>
                                {{ $reporte->vendidos()->count() }} {{ $reporte->vendidos()->count() === 1 ? 'pedido' : 'pedidos' }}
                                ({{ $reporte->aDomicilio() }} a domicilio)
                            </li>
                            <li><i class="bi bi-truck"></i> Flete: ${{ number_format($reporte->totalFlete(), 2) }}</li>
                            @if ($reporte->cancelados() > 0)
                                <li class="text-danger">
                                    <i class="bi bi-x-circle"></i> {{ $reporte->cancelados() }} cancelado(s), no suman
                                </li>
                            @endif
                        </ul>
                    </div>
                    {{-- Sin fecha, el reporte toma el día de hoy (el mismo periodo de esta tarjeta) --}}
                    <div class="card-footer bg-transparent">
                        <a href="{{ route('admin.reportes.index', ['periodo' => $reporte->periodo]) }}" class="small">
                            Ver reporte <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Material más vendido del mes, con lo guardado en cada pedido (pivote), no con el precio actual --}}
    @php($productosMes = $reportes['Este mes']->productos()->take(5))
    <div class="card">
        <div class="card-header">
            <h2 class="h5 mb-0"><i class="bi bi-bar-chart"></i> Lo más vendido este mes</h2>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Producto</th>
                        <th class="text-end">Cantidad</th>
                        <th class="text-end">Importe</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($productosMes as $producto)
                        <tr>
                            <td>{{ $producto['nombre'] }}</td>
                            <td class="text-end">{{ number_format($producto['cantidad']) }} <span class="text-muted small">{{ $producto['unidad'] }}</span></td>
                            <td class="text-end">${{ number_format($producto['importe'], 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-center text-muted py-4">Todavía no hay ventas este mes.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layout-admin>
