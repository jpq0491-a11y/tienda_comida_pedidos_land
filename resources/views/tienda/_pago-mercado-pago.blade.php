{{-- Forma de pago de un pedido con Mercado Pago (se usa en la confirmación, a domicilio y en planta) --}}
<p class="mb-3">
    <i class="bi bi-credit-card text-tienda me-1"></i>
    <strong>Pago con Mercado Pago</strong>
    @if ($pedido->pagado_at)
        <br><span class="text-success small"><i class="bi bi-check-circle"></i> Pagado el {{ $pedido->pagado_at->format('d/m/Y \a \l\a\s H:i') }}</span>
    @else
        <br><span class="text-danger small"><i class="bi bi-hourglass-split"></i> Pago pendiente</span>
    @endif
</p>
