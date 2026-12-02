<?php

use App\Jobs\EnviarAvisoTelegram;
use App\Models\Aviso;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
| Avisos a Telegram desde el panel (AvisoController + EnviarAvisoTelegram).
| Http::fake() simula la API de Telegram; nunca se manda nada real.
*/

beforeEach(function () {
    $this->admin = User::factory()->admin()->create(['name' => 'Juan Admin']);
});

function conTelegram(): void
{
    config(['services.telegram.token' => 'TOKEN', 'services.telegram.chat_id' => '123']);
}

/* ---------- Formulario ---------- */

test('el admin ve el formulario y el historial', function () {
    conTelegram();

    $this->actingAs($this->admin)->get(route('admin.avisos.index'))
        ->assertOk()
        ->assertSee('Nuevo aviso')
        ->assertSee('<textarea', false)
        ->assertSee('Todavía no has mandado avisos.');
});

test('sin Telegram configurado no muestra el formulario', function () {
    $this->actingAs($this->admin)->get(route('admin.avisos.index'))
        ->assertOk()
        ->assertSee('Telegram no está configurado')
        ->assertDontSee('<textarea', false);
});

test('el menú del panel lleva a los avisos', function () {
    $this->actingAs($this->admin)->get(route('admin.inicio'))
        ->assertSee('href="'.route('admin.avisos.index').'"', false);
});

/* ---------- Guardar y enviar ---------- */

test('el admin manda un aviso: se guarda con su autor y va a la cola', function () {
    // Dado
    Queue::fake();
    conTelegram();

    // Cuando: con espacios y saltos de línea de más en las orillas
    $respuesta = $this->actingAs($this->admin)
        ->post(route('admin.avisos.store'), ['mensaje' => "  \nMañana sábado abrimos de 8 a 12.\nSaludos \n "]);

    // Entonces
    $respuesta->assertRedirect(route('admin.avisos.index'))
        ->assertSessionHas('exito', 'El aviso se está enviando a Telegram.');
    $this->assertDatabaseHas('avisos', [
        'user_id' => $this->admin->id,
        'mensaje' => "Mañana sábado abrimos de 8 a 12.\nSaludos",
        'enviado_at' => null,
    ]);
    Queue::assertPushed(EnviarAvisoTelegram::class, fn ($job) => $job->aviso->is(Aviso::sole()));
});

test('sin Telegram configurado no se guarda el aviso', function () {
    Queue::fake();

    $this->actingAs($this->admin)->post(route('admin.avisos.store'), ['mensaje' => 'Hola a todos'])
        ->assertSessionHas('error');

    $this->assertDatabaseCount('avisos', 0);
    Queue::assertNothingPushed();
});

test('el aviso se valida', function (string $mensaje, string $error) {
    // Dado
    Queue::fake();
    conTelegram();

    // Cuando
    $respuesta = $this->actingAs($this->admin)->from(route('admin.avisos.index'))
        ->post(route('admin.avisos.store'), ['mensaje' => $mensaje]);

    // Entonces
    $respuesta->assertRedirect(route('admin.avisos.index'))
        ->assertSessionHasErrors(['mensaje' => $error]);
    $this->assertDatabaseCount('avisos', 0);
})->with([
    'vacío' => ['', 'Escribe el aviso.'],
    'solo espacios y saltos' => ["  \n \n ", 'Escribe el aviso.'],
    'muy corto' => [' ok ', 'El aviso debe tener al menos 3 caracteres.'],
    'muy largo' => [str_repeat('a', 2001), 'El aviso no puede tener más de 2000 caracteres.'],
]);

/* ---------- El job ---------- */

test('el job manda el aviso escapado con el nombre del autor y lo marca como enviado', function () {
    // Dado
    conTelegram();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
    $aviso = Aviso::factory()->for($this->admin)->create(['mensaje' => "Precio <nuevo> del block\nDesde el lunes"]);

    // Cuando
    EnviarAvisoTelegram::dispatchSync($aviso);

    // Entonces
    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage')
        && $r['text'] === "📢 <b>Aviso</b>\n\nPrecio &lt;nuevo&gt; del block\nDesde el lunes\n\n— Juan Admin");
    expect($aviso->fresh()->estado())->toBe('enviado')
        ->and($aviso->fresh()->enviado_at)->not->toBeNull();
});

test('si Telegram falla, el aviso guarda el motivo', function () {
    // Dado
    conTelegram();
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400)]);
    $aviso = Aviso::factory()->for($this->admin)->create();

    // Cuando: en la cola "sync" el error llega hasta aquí después de llamar a failed()
    try {
        EnviarAvisoTelegram::dispatchSync($aviso);
    } catch (Throwable) {
        //
    }

    // Entonces
    expect($aviso->fresh()->estado())->toBe('fallo')
        ->and($aviso->fresh()->error)->toContain('chat not found');
});

test('si quitaron Telegram del .env, el aviso en cola queda como no enviado', function () {
    Http::fake();
    $aviso = Aviso::factory()->for($this->admin)->create();

    EnviarAvisoTelegram::dispatchSync($aviso);

    Http::assertNothingSent();
    expect($aviso->fresh()->error)->toBe('Telegram no está configurado en el .env.');
});

/* ---------- Historial ---------- */

test('el historial muestra cada aviso con su estado, del más reciente al más viejo', function () {
    // Dado
    conTelegram();
    Aviso::factory()->for($this->admin)->enviado()->create(['mensaje' => 'Primero', 'created_at' => now()->subHours(2)]);
    Aviso::factory()->for($this->admin)->fallido()->create(['mensaje' => 'Segundo', 'created_at' => now()->subHour()]);
    Aviso::factory()->for($this->admin)->create(['mensaje' => "Tercero\ncon <dos> líneas"]);

    // Cuando / Entonces
    $this->actingAs($this->admin)->get(route('admin.avisos.index'))
        ->assertOk()
        // En cada renglón la insignia de estado va antes del texto
        ->assertSeeInOrder(['Enviando…', 'Tercero', 'No se envió', 'Segundo', 'chat not found', 'Enviado', 'Primero'])
        ->assertSee("Tercero<br />\ncon &lt;dos&gt; líneas", false);
});

test('si se borró la cuenta del autor, el aviso se conserva', function () {
    $autor = User::factory()->admin()->create();
    Aviso::factory()->for($autor)->enviado()->create(['mensaje' => 'Aviso viejo']);

    $autor->delete();

    expect(Aviso::sole()->user_id)->toBeNull();
    $this->actingAs($this->admin)->get(route('admin.avisos.index'))
        ->assertSee('Aviso viejo')
        ->assertSee('Usuario eliminado');
});

test('el historial se pagina de 15 en 15 sin consultas de más (N+1)', function () {
    Aviso::factory()->count(16)->enviado()->create();
    Model::preventLazyLoading();

    $this->actingAs($this->admin)->get(route('admin.avisos.index'))
        ->assertOk()
        ->assertSee('Siguiente');
    $this->actingAs($this->admin)->get(route('admin.avisos.index', ['page' => 2]))->assertOk();
});

/* ---------- Permisos ---------- */

test('un cliente no puede ver ni mandar avisos', function () {
    $cliente = User::factory()->create();

    $this->actingAs($cliente)->get(route('admin.avisos.index'))->assertForbidden();
    $this->actingAs($cliente)->post(route('admin.avisos.store'), ['mensaje' => 'Hola'])->assertForbidden();
    $this->assertDatabaseCount('avisos', 0);
});

test('un invitado es mandado al login', function () {
    $this->get(route('admin.avisos.index'))->assertRedirect(route('login'));
    $this->post(route('admin.avisos.store'), ['mensaje' => 'Hola'])->assertRedirect(route('login'));
});
