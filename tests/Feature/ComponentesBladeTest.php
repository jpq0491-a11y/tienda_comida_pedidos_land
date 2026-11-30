<?php

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;

/*
| Pruebas de los componentes Blade reutilizables <x-alertas-flash> y <x-boton-borrar>.
| Las demás pruebas revisan la sesión (assertSessionHas), no el HTML;
| aquí se comprueba que los mensajes y los formularios sí se pintan en las páginas.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

/* ---------- <x-alertas-flash> ---------- */

test('el panel admin muestra los mensajes flash de éxito y de error', function () {
    // Dado: la sesión trae los dos mensajes (como después de un redirect con ->with())
    // Cuando
    $respuesta = $this->actingAs($this->admin)
        ->withSession(['exito' => 'Categoría guardada.', 'error' => 'No se pudo borrar.'])
        ->get(route('admin.categorias.index'));

    // Entonces: salen en una alerta verde y otra roja
    $respuesta->assertOk()
        ->assertSee('alert-success', false)
        ->assertSee('Categoría guardada.')
        ->assertSee('alert-danger', false)
        ->assertSee('No se pudo borrar.');
});

test('la tienda muestra los mensajes flash de éxito y de error', function () {
    $this->withSession(['exito' => 'Producto agregado al carrito.', 'error' => 'Ese producto ya no está disponible.'])
        ->get(route('catalogo'))
        ->assertOk()
        ->assertSee('Producto agregado al carrito.')
        ->assertSee('Ese producto ya no está disponible.');
});

test('sin mensajes en la sesión no se pinta ninguna alerta', function () {
    $this->actingAs($this->admin)->get(route('admin.categorias.index'))
        ->assertOk()
        ->assertDontSee('alert-success', false)
        ->assertDontSee('alert-danger', false);
});

/* ---------- <x-boton-borrar> ---------- */

test('el componente arma un formulario DELETE con confirmación', function () {
    // Dado / Cuando: se pinta solo, en tamaño chico y con una clase extra
    $vista = $this->blade(
        '<x-boton-borrar action="/admin/categorias/7" mensaje="¿Seguro que quieres borrar esta categoría?" chico class="d-inline" />'
    );

    // Entonces: va a la acción por POST con _method DELETE, token y la pregunta en el confirm()
    $vista->assertSee('action="/admin/categorias/7"', false)
        ->assertSee('method="POST"', false)
        ->assertSee('class="d-inline"', false)
        ->assertSee('name="_method" value="DELETE"', false)
        ->assertSee('name="_token"', false)
        ->assertSee("confirm('¿Seguro que quieres borrar esta categoría?')", false)
        ->assertSee('btn btn-outline-danger btn-sm', false);
});

test('sin chico el botón es de tamaño normal', function () {
    $this->blade('<x-boton-borrar action="/x" mensaje="¿Seguro?" />')
        ->assertSee('class="btn btn-outline-danger"', false)
        ->assertDontSee('btn-sm', false);
});

test('el listado de categorías tiene el botón de borrar de cada una', function () {
    $categoria = Categoria::factory()->create();

    $this->actingAs($this->admin)->get(route('admin.categorias.index'))
        ->assertOk()
        ->assertSee('action="'.route('admin.categorias.destroy', $categoria).'"', false)
        ->assertSee("confirm('¿Seguro que quieres borrar esta categoría?')", false);
});

test('el listado y el detalle de productos tienen el botón de borrar', function () {
    $producto = Producto::factory()->create();
    $accion = 'action="'.route('admin.productos.destroy', $producto).'"';

    $this->actingAs($this->admin)->get(route('admin.productos.index'))
        ->assertOk()
        ->assertSee($accion, false)
        ->assertSee("confirm('¿Seguro que quieres borrar este producto?')", false);

    $this->actingAs($this->admin)->get(route('admin.productos.show', $producto))
        ->assertOk()
        ->assertSee($accion, false)
        ->assertSee("confirm('¿Seguro que quieres borrar este producto?')", false);
});
