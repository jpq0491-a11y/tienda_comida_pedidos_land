<x-layout-tienda titulo="Pedido {{ $pedido->folio }}">
    <section class="py-5">
        <div class="container px-4 px-lg-5">
            <div class="text-center mb-4">
                <i class="bi bi-bag-check-fill display-4 text-tienda"></i>
                <h1 class="fw-bolder mt-2 mb-1">Pedido {{ $pedido->folio }}</h1>
                <p class="text-body-secondary mb-0">Hecho el {{ $pedido->created_at->format('d/m/Y \a \l\a\s H:i') }}</p>
            </div>

            {{-- Eligió Mercado Pago y no ha pagado (canceló, se rechazó la tarjeta o cerró la página):
                 puede volver a intentarlo. El pedido se prepara hasta que se apruebe el pago --}}
            @if ($pedido->espera_pago)
                <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-3 mx-auto mb-4" style="max-width: 52rem;">
                    <span>
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        <strong>Falta pagar tu pedido.</strong> Lo preparamos en cuanto se apruebe el pago.
                    </span>
                    <a class="btn btn-tienda" href="{{ route('pago.iniciar', $pedido) }}">
                        <i class="bi bi-credit-card me-1"></i>Pagar ahora con Mercado Pago
                    </a>
                </div>
            @endif

            <div class="row g-4 justify-content-center">
                {{-- Entrega y pago --}}
                <div class="col-lg-5">
                    <div class="bg-white rounded-3 p-4 h-100">
                        <h5 class="fw-bolder mb-3">Entrega y pago</h5>
                        {{-- Estado guardado en la base de datos; lo cambia el admin desde el panel --}}
                        <p class="mb-3">
                            Estado: <x-estado-pedido :estado="$pedido->estado" />
                        </p>
                        <p class="mb-3">
                            <i class="bi bi-person text-tienda me-1"></i>
                            A nombre de <strong>{{ $pedido->nombre_cliente }}</strong>
                            {{-- El teléfono solo lo ve el dueño del pedido o el admin (PedidoPolicy@view):
                                 la página de confirmación es pública y cualquiera con el enlace podría verlo --}}
                            @can('view', $pedido)
                                <br><span class="text-body-secondary small">Tel. {{ $pedido->telefono }}</span>
                            @endcan
                        </p>
                        @if ($pedido->tipo_entrega === 'domicilio')
                            <p class="mb-3">
                                <i class="bi bi-house-door text-tienda me-1"></i>
                                <strong>Entrega a domicilio</strong>
                                <br><span class="text-body-secondary small">{{ $pedido->direccion_completa }}</span>
                                @if ($pedido->referencia)
                                    <br><span class="text-body-secondary small">Referencia: {{ $pedido->referencia }}</span>
                                @endif
                            </p>
                            @if ($pedido->metodo_pago === 'mercado_pago')
                                @include('tienda._pago-mercado-pago')
                            @else
                                <p class="mb-3">
                                    <i class="bi bi-cash-coin text-tienda me-1"></i>
                                    <strong>Pago en efectivo</strong> al recibir tu pedido.
                                    @if ($pedido->cambio !== null)
                                        <br><span class="text-body-secondary small">
                                            Pagas con ${{ number_format($pedido->paga_con, 2) }}, tu cambio: ${{ number_format($pedido->cambio, 2) }}
                                        </span>
                                    @else
                                        <br><span class="text-body-secondary small">Pagas con el monto exacto.</span>
                                    @endif
                                </p>
                            @endif
                            <p class="mb-0 text-body-secondary small">
                                ¿Dudas? Llama a {{ $pedido->sucursal->nombre }}: {{ $pedido->sucursal->telefono }}
                            </p>
                        @else
                            <p class="mb-3">
                                <i class="bi bi-shop text-tienda me-1"></i>
                                <strong>Recoger en planta</strong>
                                <br><span class="text-body-secondary small">{{ $pedido->sucursal->nombre }}: {{ $pedido->sucursal->direccion }}</span>
                                <br><span class="text-body-secondary small">Tel. {{ $pedido->sucursal->telefono }}</span>
                            </p>
                            @if ($pedido->metodo_pago === 'mercado_pago')
                                @include('tienda._pago-mercado-pago')
                            @else
                                <p class="mb-0">
                                    <i class="bi bi-cash-coin text-tienda me-1"></i>
                                    <strong>Pago en efectivo</strong> al recoger tu pedido.
                                </p>
                            @endif
                        @endif
                        @if ($pedido->notas)
                            <p class="mt-3 mb-0">
                                <i class="bi bi-chat-left-text text-tienda me-1"></i>
                                <strong>Notas:</strong> {{ $pedido->notas }}
                            </p>
                        @endif
                    </div>
                </div>

                {{-- Productos: cantidad y precio salen de la tabla pivote (lo que se cobró, no el precio actual) --}}
                <div class="col-lg-5">
                    <div class="bg-white rounded-3 p-4 h-100">
                        <h5 class="fw-bolder mb-3">Tu pedido</h5>
                        <ul class="list-unstyled mb-0">
                            @foreach ($pedido->productos as $producto)
                                <li class="d-flex justify-content-between gap-2 py-2 border-bottom">
                                    <span>
                                        {{ $producto->pivot->cantidad }} × {{ $producto->nombre }}
                                        <br><span class="text-body-secondary small">${{ number_format($producto->pivot->precio_unitario, 2) }} por {{ $producto->unidad_texto }}</span>
                                    </span>
                                    <span class="text-nowrap">${{ number_format($producto->pivot->subtotal, 2) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        {{-- Flete guardado en el pedido (0 si recoge en planta) --}}
                        @if ($pedido->costo_envio > 0)
                            <div class="d-flex justify-content-between pt-2 text-body-secondary">
                                <span>Flete ({{ number_format($pedido->distancia_km, 1) }} km)</span>
                                <span>${{ number_format($pedido->costo_envio, 2) }}</span>
                            </div>
                        @endif
                        <div class="d-flex justify-content-between fs-5 mt-3">
                            <span>Total</span>
                            <span class="precio">${{ number_format($pedido->total, 2) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-center flex-wrap gap-2 mt-4">
                {{-- Si el pedido es de su cuenta, puede ir a su historial (la vista también se usa en Mis pedidos) --}}
                @if ($pedido->user_id !== null && $pedido->user_id === auth()->id())
                    <a class="btn btn-outline-tienda" href="{{ route('mis-pedidos.index') }}">
                        <i class="bi bi-receipt"></i> Mis pedidos
                    </a>
                @endif
                {{-- Ticket en PDF: solo para el dueño del pedido o el admin (el invitado no tiene cuenta) --}}
                @can('view', $pedido)
                    <a class="btn btn-outline-tienda" href="{{ route('pedido.ticket', $pedido) }}">
                        <i class="bi bi-file-earmark-pdf"></i> Descargar ticket
                    </a>
                @endcan
                <a class="btn btn-tienda" href="{{ route('catalogo') }}">Volver al catálogo</a>
            </div>
        </div>
    </section>
</x-layout-tienda>
