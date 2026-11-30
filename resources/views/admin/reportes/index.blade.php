<x-layout-admin titulo="Reportes de ventas">
    <x-titulo-pagina titulo="Reportes de ventas">
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.reportes.pdf', ['periodo' => $reporte->periodo, 'fecha' => $fecha]) }}" class="btn btn-danger">
                <i class="bi bi-file-earmark-pdf"></i> Descargar PDF
            </a>
            {{-- Manda el mismo reporte (PDF + resumen) al chat de Telegram; solo si el bot está configurado --}}
            @if ($telegramConfigurado)
                <form action="{{ route('admin.reportes.telegram') }}" method="POST">
                    @csrf
                    <input type="hidden" name="periodo" value="{{ $reporte->periodo }}">
                    <input type="hidden" name="fecha" value="{{ $fecha }}">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-telegram"></i> Enviar a Telegram
                    </button>
                </form>
            @endif
        </div>
    </x-titulo-pagina>

    <x-errores-formulario />

    {{-- GET: el periodo y la fecha quedan en la URL, así el reporte se puede volver a abrir o compartir --}}
    <form action="{{ route('admin.reportes.index') }}" method="GET" class="card card-body mb-4">
        <div class="row g-2 align-items-end">
            <div class="col-sm-4 col-md-3">
                <label for="periodo" class="form-label">Periodo</label>
                <select id="periodo" name="periodo" class="form-select" required>
                    @foreach (App\Services\ReporteVentas::PERIODOS as $clave => $texto)
                        <option value="{{ $clave }}" @selected($reporte->periodo === $clave)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-5 col-md-4">
                <label for="fecha" class="form-label">Fecha</label>
                <input type="date" id="fecha" name="fecha" class="form-control" value="{{ $fecha }}"
                    max="{{ today()->format('Y-m-d') }}" required aria-describedby="ayuda-fecha">
            </div>
            <div class="col-sm-3 col-md-2">
                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-search"></i> Ver
                </button>
            </div>
        </div>
        <div id="ayuda-fecha" class="form-text">Para la semana y el mes, elige cualquier día dentro de ellos.</div>
    </form>

    <h2 class="h4 mb-3">
        {{ App\Services\ReporteVentas::PERIODOS[$reporte->periodo] }}:
        <span class="text-muted">{{ $reporte->titulo() }}</span>
    </h2>

    {{-- Resumen. Venta = todo pedido que no esté cancelado (ver ReporteVentas) --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card card-body h-100">
                <div class="text-muted small">Total vendido</div>
                <div class="fs-4 fw-semibold">${{ number_format($reporte->totalVendido(), 2) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card card-body h-100">
                <div class="text-muted small">Pedidos</div>
                <div class="fs-4 fw-semibold">{{ $reporte->vendidos()->count() }}</div>
                <div class="small text-muted">{{ $reporte->aDomicilio() }} a domicilio</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card card-body h-100">
                <div class="text-muted small">De eso, flete</div>
                <div class="fs-4 fw-semibold">${{ number_format($reporte->totalFlete(), 2) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card card-body h-100">
                <div class="text-muted small">Cancelados (no suman)</div>
                <div class="fs-4 fw-semibold">{{ $reporte->cancelados() }}</div>
            </div>
        </div>
    </div>

    {{-- Semana y mes: cómo se repartieron las ventas por día --}}
    @if ($reporte->periodo !== 'dia')
        <div class="card mb-4">
            <div class="card-header"><h3 class="h5 mb-0"><i class="bi bi-calendar3"></i> Ventas por día</h3></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Día</th>
                            <th class="text-end">Pedidos</th>
                            <th class="text-end">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reporte->porDia() as $dia)
                            <tr @class(['text-muted' => $dia['pedidos'] === 0])>
                                <td>{{ ucfirst($dia['fecha']->translatedFormat('l d/m')) }}</td>
                                <td class="text-end">{{ $dia['pedidos'] }}</td>
                                <td class="text-end">${{ number_format($dia['total'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><h3 class="h5 mb-0"><i class="bi bi-receipt"></i> Pedidos</h3></div>
                @include('admin.pedidos._tabla', [
                    'pedidos' => $reporte->vendidos(),
                    'vacio' => 'No hubo pedidos en este periodo.',
                ])
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><h3 class="h5 mb-0"><i class="bi bi-bar-chart"></i> Material vendido</h3></div>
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
                            @forelse ($reporte->productos() as $producto)
                                <tr>
                                    <td>{{ $producto['nombre'] }}</td>
                                    <td class="text-end">{{ number_format($producto['cantidad']) }} <span class="text-muted small">{{ $producto['unidad'] }}</span></td>
                                    <td class="text-end">${{ number_format($producto['importe'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4">Sin ventas.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</x-layout-admin>
