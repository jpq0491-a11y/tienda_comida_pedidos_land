@props(['titulo' => 'Panel de administración'])

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $titulo }} | {{ config('app.name') }}</title>

    {{-- Bootstrap e íconos descargados en public/ (no se usa @vite aquí) --}}
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
</head>
<body class="bg-light">
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container">
            <a class="navbar-brand" href="{{ route('admin.inicio') }}">
                <i class="bi bi-bricks"></i> {{ config('app.name') }}
            </a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuAdmin"
                aria-controls="menuAdmin" aria-expanded="false" aria-label="Abrir menú">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="menuAdmin">
                {{-- Los enlaces del panel solo se muestran a quien pasa el Gate 'administrar' --}}
                @can('administrar')
                    <ul class="navbar-nav me-auto">
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.inicio') ? 'active' : '' }}"
                                href="{{ route('admin.inicio') }}">
                                <i class="bi bi-house"></i> Inicio
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.categorias.*') ? 'active' : '' }}"
                                href="{{ route('admin.categorias.index') }}">
                                <i class="bi bi-tags"></i> Categorías
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.productos.*') ? 'active' : '' }}"
                                href="{{ route('admin.productos.index') }}">
                                <i class="bi bi-bricks"></i> Productos
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.pedidos.*') ? 'active' : '' }}"
                                href="{{ route('admin.pedidos.index') }}">
                                <i class="bi bi-receipt"></i> Pedidos
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.clientes.*') ? 'active' : '' }}"
                                href="{{ route('admin.clientes.index') }}">
                                <i class="bi bi-people"></i> Clientes
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.reportes.*') ? 'active' : '' }}"
                                href="{{ route('admin.reportes.index') }}">
                                <i class="bi bi-file-earmark-bar-graph"></i> Reportes
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('admin.avisos.*') ? 'active' : '' }}"
                                href="{{ route('admin.avisos.index') }}">
                                <i class="bi bi-megaphone"></i> Avisos
                            </a>
                        </li>
                    </ul>
                @endcan

                <div class="d-flex align-items-center gap-3 ms-auto">
                    {{-- Ir a la tienda pública; desde ahí el botón "Panel" de la navbar regresa aquí --}}
                    <a class="btn btn-outline-light btn-sm" href="{{ route('home') }}">
                        <i class="bi bi-shop"></i> Ver tienda
                    </a>
                    <span class="navbar-text">
                        <i class="bi bi-person-circle"></i> {{ auth()->user()->name }}
                    </span>
                    <form action="{{ route('logout') }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-outline-light btn-sm">
                            <i class="bi bi-box-arrow-right"></i> Cerrar sesión
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </nav>

    <main class="container py-4">
        {{-- Éxito al guardar, editar o borrar; error si no se pudo (por ejemplo, borrar una categoría con productos) --}}
        <x-alertas-flash />

        {{ $slot }}
    </main>

    <script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
</body>
</html>
