<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;

/*
| Los formularios del starter kit (registro, login, "Mi cuenta") no traen messages() propios:
| usan los textos de lang/es (validation.php, auth.php, passwords.php y es.json).
| Estas pruebas revisan que se vean en español y no en inglés.
*/

test('los errores del registro salen en español con el nombre del campo traducido', function () {
    // Cuando: se manda el registro vacío y con datos mal escritos
    $respuesta = $this->post(route('register.store'), [
        'name' => '',
        'email' => 'no-es-correo',
        'password' => '123',
        'password_confirmation' => '456',
    ]);

    // Entonces
    $respuesta->assertSessionHasErrors([
        'name' => 'El campo nombre es obligatorio.',
        'email' => 'El campo correo electrónico debe ser un correo electrónico válido.',
    ]);
    expect(session('errors')->get('password'))
        ->toContain('El campo contraseña debe tener al menos 8 caracteres.')
        ->toContain('La confirmación de contraseña no coincide.');
});

test('no deja registrar un correo que ya existe y lo avisa en español', function () {
    User::factory()->create(['email' => 'ana@ejemplo.com']);

    $this->post(route('register.store'), [
        'name' => 'Ana',
        'email' => 'ana@ejemplo.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors(['email' => 'El correo electrónico ya está registrado.']);
});

test('un login con datos incorrectos avisa en español', function () {
    User::factory()->create(['email' => 'ana@ejemplo.com']);

    $this->post(route('login.store'), ['email' => 'ana@ejemplo.com', 'password' => 'otra-cosa'])
        ->assertSessionHasErrors(['email' => 'El correo o la contraseña no son correctos.']);

    $this->assertGuest();
});

test('el correo para verificar la cuenta está en español', function () {
    $usuario = User::factory()->unverified()->create();

    // Cuando: se arma el correo que manda Laravel al registrarse
    $correo = (new VerifyEmail)->toMail($usuario);

    // Entonces
    expect($correo->subject)->toBe('Verifica tu correo electrónico')
        ->and($correo->actionText)->toBe('Verificar correo')
        ->and($correo->introLines)->toContain('Haz clic en el botón para verificar tu correo electrónico.');
});

test('el correo para cambiar la contraseña está en español', function () {
    $usuario = User::factory()->create();

    $correo = (new ResetPassword('token-de-prueba'))->toMail($usuario);

    expect($correo->subject)->toBe('Cambia tu contraseña')
        ->and($correo->actionText)->toBe('Cambiar contraseña')
        ->and($correo->outroLines)->toContain('Este enlace vence en 60 minutos.');
});

test('la paginación del panel dice Anterior y Siguiente', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->count(16)->create();

    // Los clientes se listan de 15 en 15: con 16 hay una segunda página
    $this->actingAs($admin)->get(route('admin.clientes.index'))
        ->assertOk()
        ->assertSee('Siguiente')
        ->assertDontSee('Next');
});
