{{--
    Formulario DELETE con confirmación del navegador.
    Uso: <x-boton-borrar :action="route('admin.productos.destroy', $producto)" mensaje="¿Seguro...?" chico class="d-inline" />
--}}
@props(['action', 'mensaje', 'chico' => false])

<form action="{{ $action }}" method="POST" {{ $attributes }}
    onsubmit="return confirm(@js($mensaje))">
    @csrf
    @method('DELETE')
    <button type="submit" @class(['btn btn-outline-danger', 'btn-sm' => $chico])>
        <i class="bi bi-trash"></i> Borrar
    </button>
</form>
