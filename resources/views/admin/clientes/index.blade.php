<x-layout-admin titulo="Clientes">
    <x-titulo-pagina titulo="Clientes" />

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h2 class="h5 mb-0"><i class="bi bi-people"></i> Clientes con cuenta</h2>
            {{-- total() cuenta a todos los clientes, no solo los de esta página --}}
            <span class="badge text-bg-secondary">{{ $clientes->total() }}</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Nombre</th>
                        <th>Correo</th>
                        <th>Registro</th>
                        <th class="text-center">Pedidos</th>
                        <th class="text-end">Total comprado</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($clientes as $cliente)
                        <tr>
                            <td class="fw-semibold">
                                <a href="{{ route('admin.clientes.show', $cliente) }}">{{ $cliente->name }}</a>
                            </td>
                            <td>{{ $cliente->email }}</td>
                            <td class="text-nowrap">{{ $cliente->created_at->format('d/m/Y') }}</td>
                            {{-- pedidos_count y pedidos_sum_total vienen de withCount/withSum: no hacen otra consulta --}}
                            <td class="text-center">{{ $cliente->pedidos_count }}</td>
                            <td class="text-end">${{ number_format($cliente->pedidos_sum_total ?? 0, 2) }}</td>
                            <td class="text-end">
                                <a href="{{ route('admin.clientes.show', $cliente) }}" class="btn btn-sm btn-outline-primary text-nowrap">
                                    <i class="bi bi-eye"></i> Ver historial
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">Todavía no hay clientes registrados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">
        {{ $clientes->links() }}
    </div>
</x-layout-admin>
