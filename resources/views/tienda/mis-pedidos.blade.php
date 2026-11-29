<x-layout-tienda titulo="Mis pedidos">
    <section class="py-5">
        <div class="container px-4 px-lg-5">
            <h1 class="fw-bolder mb-4"><i class="bi bi-receipt text-tienda"></i> Mis pedidos</h1>

            @if ($pedidos->isEmpty())
                <div class="bg-white rounded-3 p-5 text-center">
                    <i class="bi bi-bag display-4 text-body-secondary"></i>
                    <p class="mt-3 mb-4">Todavía no tienes pedidos con tu cuenta.</p>
                    <a class="btn btn-tienda" href="{{ route('catalogo') }}">Ver el catálogo</a>
                </div>
            @else
                <div class="bg-white rounded-3 p-3 p-md-4">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">Folio</th>
                                    <th scope="col">Fecha</th>
                                    <th scope="col">Productos</th>
                                    <th scope="col">Entrega</th>
                                    <th scope="col">Estado</th>
                                    <th scope="col" class="text-end">Total</th>
                                    <th scope="col"><span class="visually-hidden">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pedidos as $pedido)
                                    <tr>
                                        <td class="fw-semibold text-nowrap">{{ $pedido->folio }}</td>
                                        <td class="text-nowrap">{{ $pedido->created_at->format('d/m/Y H:i') }}</td>
                                        {{-- Resumen: "500 × Block hueco, 2 × Brocal". Los productos ya vienen cargados (with en el controlador) --}}
                                        <td class="small">
                                            {{ $pedido->productos->map(fn ($producto) => $producto->pivot->cantidad.' × '.$producto->nombre)->join(', ') }}
                                        </td>
                                        <td class="text-nowrap">
                                            @if ($pedido->tipo_entrega === 'domicilio')
                                                <i class="bi bi-house-door"></i> Domicilio
                                            @else
                                                <i class="bi bi-shop"></i> Recoger
                                            @endif
                                        </td>
                                        <td><x-estado-pedido :estado="$pedido->estado" /></td>
                                        <td class="text-end text-nowrap">${{ number_format($pedido->total, 2) }}</td>
                                        <td class="text-end">
                                            <a class="btn btn-outline-tienda btn-sm" href="{{ route('mis-pedidos.show', $pedido) }}">
                                                Ver
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="mt-4">
                    {{ $pedidos->links() }}
                </div>
            @endif
        </div>
    </section>
</x-layout-tienda>
