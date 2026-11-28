<x-layout-admin :titulo="'Cliente '.$cliente->name">
    <x-titulo-pagina :titulo="$cliente->name">
        <a href="{{ route('admin.clientes.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Volver a clientes
        </a>
    </x-titulo-pagina>

    <div class="card mb-4">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Correo</dt>
                <dd class="col-sm-9"><a href="mailto:{{ $cliente->email }}">{{ $cliente->email }}</a></dd>

                <dt class="col-sm-3">Cliente desde</dt>
                <dd class="col-sm-9">{{ $cliente->created_at->format('d/m/Y') }}</dd>

                <dt class="col-sm-3">Pedidos</dt>
                {{-- total() de la paginación: todos sus pedidos, no solo los de esta página --}}
                <dd class="col-sm-9">{{ $pedidos->total() }}</dd>

                <dt class="col-sm-3">Total comprado</dt>
                <dd class="col-sm-9 mb-0">${{ number_format($totalGastado, 2) }}</dd>
            </dl>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="h5 mb-0"><i class="bi bi-receipt"></i> Historial de pedidos</h2>
        </div>
        {{-- Misma tabla que la lista de pedidos: cada folio lleva a admin.pedidos.show --}}
        @include('admin.pedidos._tabla', ['pedidos' => $pedidos, 'vacio' => 'Este cliente todavía no tiene pedidos.'])
    </div>

    <div class="mt-3">
        {{ $pedidos->links() }}
    </div>
</x-layout-admin>
