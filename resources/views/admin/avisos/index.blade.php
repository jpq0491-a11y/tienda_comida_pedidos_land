<x-layout-admin titulo="Avisos a Telegram">
    <x-titulo-pagina titulo="Avisos a Telegram" />

    <div class="row g-4">
        {{-- Formulario: el texto se manda tal cual al chat del negocio --}}
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h2 class="h5 mb-0"><i class="bi bi-megaphone"></i> Nuevo aviso</h2></div>
                <div class="card-body">
                    @if (! $telegramConfigurado)
                        <div class="alert alert-warning mb-0">
                            Telegram no está configurado. Agrega <code>TELEGRAM_BOT_TOKEN</code> y
                            <code>TELEGRAM_CHAT_ID</code> en el <code>.env</code> para mandar avisos.
                        </div>
                    @else
                        <x-errores-formulario />

                        <form action="{{ route('admin.avisos.store') }}" method="POST">
                            @csrf
                            <div class="mb-3">
                                <label for="mensaje" class="form-label">Mensaje</label>
                                <textarea id="mensaje" name="mensaje" rows="6"
                                    class="form-control @error('mensaje') is-invalid @enderror"
                                    minlength="3" maxlength="2000" required
                                    placeholder="Por ejemplo: Mañana sábado abrimos de 8:00 a 12:00."
                                    aria-describedby="ayuda-mensaje">{{ old('mensaje') }}</textarea>
                                @error('mensaje')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div id="ayuda-mensaje" class="form-text">
                                    Hasta 2000 caracteres. Se envía al chat de Telegram del negocio con tu nombre.
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-telegram"></i> Enviar a Telegram
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        {{-- Historial: lo más reciente primero --}}
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h2 class="h5 mb-0"><i class="bi bi-clock-history"></i> Enviados</h2></div>
                <ul class="list-group list-group-flush">
                    @forelse ($avisos as $aviso)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <span class="small text-muted">
                                    {{ $aviso->created_at->format('d/m/Y H:i') }} · {{ $aviso->user?->name ?? 'Usuario eliminado' }}
                                </span>
                                @switch($aviso->estado())
                                    @case('enviado')
                                        <span class="badge text-bg-success">Enviado</span>
                                        @break
                                    @case('fallo')
                                        <span class="badge text-bg-danger">No se envió</span>
                                        @break
                                    @default
                                        <span class="badge text-bg-secondary">Enviando…</span>
                                @endswitch
                            </div>
                            {{-- e() escapa el texto y nl2br respeta los saltos de línea --}}
                            <p class="mb-0">{!! nl2br(e($aviso->mensaje)) !!}</p>
                            @if ($aviso->error)
                                <p class="small text-danger mb-0 mt-1">{{ $aviso->error }}</p>
                            @endif
                        </li>
                    @empty
                        <li class="list-group-item text-center text-muted py-4">Todavía no has mandado avisos.</li>
                    @endforelse
                </ul>
            </div>
            <div class="mt-3">{{ $avisos->links() }}</div>
        </div>
    </div>
</x-layout-admin>
