<?php

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;

/*
| Pruebas del CRUD de categorías del panel admin.
| Los permisos (invitado → login, usuario normal → 403) ya los cubre PanelAdminTest;
| aquí se prueba lo que hace cada acción. RefreshDatabase viene de tests/Pest.php.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

/* ---------- Listado y formularios ---------- */

test('el admin ve el listado de categorías en orden y con su número de productos', function () {
    // Dado: dos categorías, la de orden 1 con dos productos
    $concreto = Categoria::factory()->create(['nombre' => 'Concreto', 'orden' => 2]);
    $blocks = Categoria::factory()->create(['nombre' => 'Blocks', 'orden' => 1]);
    Producto::factory()->count(2)->for($blocks)->create();

    // Cuando
    $respuesta = $this->actingAs($this->admin)->get(route('admin.categorias.index'));

    // Entonces: Blocks sale antes que Concreto, con sus 2 productos
    $respuesta->assertOk()
        ->assertSeeInOrder(['Blocks', '2', 'Concreto'])
        ->assertSee($concreto->nombre);
});

test('el listado vacío muestra un aviso', function () {
    $this->actingAs($this->admin)->get(route('admin.categorias.index'))
        ->assertOk()
        ->assertSee('Todavía no hay categorías.');
});

test('el formulario de crear propone el siguiente número de orden', function () {
    // Dado
    Categoria::factory()->create(['orden' => 4]);

    // Cuando / Entonces: el campo orden ya trae 5
    $this->actingAs($this->admin)->get(route('admin.categorias.create'))
        ->assertOk()
        ->assertSee('value="5"', false);
});

test('el formulario de editar muestra los datos de la categoría', function () {
    $categoria = Categoria::factory()->create(['nombre' => 'Tabicones']);

    $this->actingAs($this->admin)->get(route('admin.categorias.edit', $categoria))
        ->assertOk()
        ->assertSee('value="Tabicones"', false);
});

/* ---------- Crear ---------- */

test('el admin crea una categoría y vuelve al listado', function () {
    // Cuando
    $respuesta = $this->actingAs($this->admin)->post(route('admin.categorias.store'), [
        'nombre' => 'Adoquines',
        'orden' => 3,
    ]);

    // Entonces
    $respuesta->assertRedirect(route('admin.categorias.index'))
        ->assertSessionHas('exito', 'Categoría creada correctamente.');
    $this->assertDatabaseHas('categorias', ['nombre' => 'Adoquines', 'orden' => 3]);
});

test('no se crea una categoría con datos inválidos', function (array $datos, array $errores) {
    // Cuando / Entonces
    $this->actingAs($this->admin)
        ->from(route('admin.categorias.create'))
        ->post(route('admin.categorias.store'), $datos)
        ->assertRedirect(route('admin.categorias.create'))
        ->assertSessionHasErrors($errores);

    $this->assertDatabaseCount('categorias', 0);
})->with([
    'sin datos' => [[], ['nombre' => 'El nombre de la categoría es obligatorio.', 'orden' => 'El orden es obligatorio.']],
    'nombre muy largo' => [['nombre' => str_repeat('a', 101), 'orden' => 1], ['nombre' => 'El nombre no puede tener más de 100 caracteres.']],
    'orden con decimales' => [['nombre' => 'Postes', 'orden' => '1.5'], ['orden' => 'El orden debe ser un número entero.']],
    'orden negativo' => [['nombre' => 'Postes', 'orden' => -1], ['orden' => 'El orden no puede ser negativo.']],
]);

test('no se crea una categoría con un nombre que ya existe', function () {
    // Dado
    Categoria::factory()->create(['nombre' => 'Blocks']);

    // Cuando / Entonces
    $this->actingAs($this->admin)->post(route('admin.categorias.store'), ['nombre' => 'Blocks', 'orden' => 2])
        ->assertSessionHasErrors(['nombre' => 'Ya existe una categoría con ese nombre.']);

    $this->assertDatabaseCount('categorias', 1);
});

/* ---------- Editar ---------- */

test('el admin edita una categoría y vuelve al listado', function () {
    // Dado
    $categoria = Categoria::factory()->create(['nombre' => 'Blocks', 'orden' => 1]);

    // Cuando
    $respuesta = $this->actingAs($this->admin)->put(route('admin.categorias.update', $categoria), [
        'nombre' => 'Blocks de concreto',
        'orden' => 7,
    ]);

    // Entonces
    $respuesta->assertRedirect(route('admin.categorias.index'))
        ->assertSessionHas('exito', 'Categoría actualizada correctamente.');
    expect($categoria->fresh())
        ->nombre->toBe('Blocks de concreto')
        ->orden->toBe(7);
});

test('al editar se puede dejar el mismo nombre, pero no el de otra categoría', function () {
    // Dado
    $blocks = Categoria::factory()->create(['nombre' => 'Blocks', 'orden' => 1]);
    Categoria::factory()->create(['nombre' => 'Concreto', 'orden' => 2]);

    // Cuando: se guarda con su mismo nombre → sin error
    $this->actingAs($this->admin)->put(route('admin.categorias.update', $blocks), ['nombre' => 'Blocks', 'orden' => 5])
        ->assertSessionHasNoErrors();

    // Cuando: se intenta usar el nombre de la otra → error y no cambia
    $this->actingAs($this->admin)->put(route('admin.categorias.update', $blocks), ['nombre' => 'Concreto', 'orden' => 5])
        ->assertSessionHasErrors(['nombre' => 'Ya existe una categoría con ese nombre.']);

    expect($blocks->fresh()->nombre)->toBe('Blocks');
});

test('no se edita una categoría con datos inválidos', function () {
    // Dado
    $categoria = Categoria::factory()->create(['nombre' => 'Blocks', 'orden' => 1]);

    // Cuando / Entonces
    $this->actingAs($this->admin)->put(route('admin.categorias.update', $categoria), ['nombre' => '', 'orden' => 'abc'])
        ->assertSessionHasErrors(['nombre', 'orden']);

    expect($categoria->fresh())
        ->nombre->toBe('Blocks')
        ->orden->toBe(1);
});

/* ---------- Borrar ---------- */

test('el admin borra una categoría sin productos y vuelve al listado', function () {
    // Dado
    $categoria = Categoria::factory()->create();

    // Cuando
    $respuesta = $this->actingAs($this->admin)->delete(route('admin.categorias.destroy', $categoria));

    // Entonces: se borra de verdad (categorías no usa soft delete)
    $respuesta->assertRedirect(route('admin.categorias.index'))
        ->assertSessionHas('exito', 'Categoría eliminada correctamente.');
    $this->assertDatabaseMissing('categorias', ['id' => $categoria->id]);
});

test('no se borra una categoría que tiene productos', function () {
    // Dado
    $categoria = Categoria::factory()->create(['nombre' => 'Blocks']);
    Producto::factory()->for($categoria)->create();

    // Cuando
    $respuesta = $this->actingAs($this->admin)->delete(route('admin.categorias.destroy', $categoria));

    // Entonces: aviso de error y la categoría sigue
    $respuesta->assertRedirect(route('admin.categorias.index'))
        ->assertSessionHas('error', 'No se puede borrar "Blocks" porque tiene productos.');
    $this->assertDatabaseHas('categorias', ['id' => $categoria->id]);
});

test('tampoco se borra si sus productos están borrados con soft delete', function () {
    // Dado: el producto sigue en la tabla aunque esté borrado
    $categoria = Categoria::factory()->create();
    Producto::factory()->for($categoria)->create()->delete();

    // Cuando
    $this->actingAs($this->admin)->delete(route('admin.categorias.destroy', $categoria))
        ->assertSessionHas('error');

    // Entonces
    $this->assertDatabaseHas('categorias', ['id' => $categoria->id]);
});

test('borrar una categoría que no existe da 404', function () {
    $this->actingAs($this->admin)->delete(route('admin.categorias.destroy', 999))->assertNotFound();
});
