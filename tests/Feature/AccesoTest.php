<?php

use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as UsuarioDeGoogle;

/**
 * Simula la vuelta de Google con esta cuenta.
 */
function volverDeGoogle(string $email, string $id = '1234567890', string $nombre = 'Ana Pérez'): void
{
    $cuenta = (new UsuarioDeGoogle)->setRaw(['email_verified' => true])->map([
        'id' => $id,
        'email' => $email,
        'name' => $nombre,
        'avatar' => 'https://lh3.googleusercontent.com/a/foto',
    ]);

    Socialite::shouldReceive('driver->user')->andReturn($cuenta);
}

beforeEach(function () {
    config([
        'services.google.client_id' => 'id-de-prueba',
        'services.google.client_secret' => 'secreto-de-prueba',
        'puya.admin_emails' => ['admin@tarpa.com'],
    ]);
});

test('un invitado va al login', function () {
    $this->get('/')->assertRedirect(route('login'));
});

test('el login muestra el botón de Google', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina
            ->component('auth/Login')
            ->where('googleConfigurado', true));
});

test('sin credenciales de Google las rutas de OAuth dan 404', function () {
    config(['services.google.client_id' => null]);

    $this->get(route('google.redirect'))->assertNotFound();
    $this->get(route('google.callback'))->assertNotFound();
});

test('quien entra por primera vez queda pendiente', function () {
    volverDeGoogle('Ana@Ejemplo.com');

    $this->get(route('google.callback'))->assertRedirect(route('inicio'));

    $usuario = User::sole();
    expect($usuario->email)->toBe('ana@ejemplo.com')
        ->and($usuario->estado)->toBe(User::ESTADO_PENDIENTE)
        ->and($usuario->rol)->toBe(User::ROL_COORDINADOR)
        ->and($usuario->email_verified_at)->not->toBeNull();

    $this->assertAuthenticatedAs($usuario);
});

test('un email de ADMIN_EMAILS entra aprobado y como admin', function () {
    volverDeGoogle('Admin@Tarpa.com');

    $this->get(route('google.callback'));

    $usuario = User::sole();
    expect($usuario->esAdmin())->toBeTrue()
        ->and($usuario->aprobado_en)->not->toBeNull();
});

test('ADMIN_EMAILS devuelve el acceso a un admin bloqueado', function () {
    User::factory()->bloqueado()->create(['email' => 'admin@tarpa.com', 'google_id' => '1234567890']);

    volverDeGoogle('admin@tarpa.com');
    $this->get(route('google.callback'));

    expect(User::sole()->esAdmin())->toBeTrue();
});

test('una cuenta que ya existía por email se vincula y no se duplica', function () {
    $existente = User::factory()->create(['email' => 'ana@ejemplo.com', 'google_id' => null]);

    volverDeGoogle('ana@ejemplo.com', id: '999');
    $this->get(route('google.callback'));

    expect(User::count())->toBe(1)
        ->and($existente->fresh()->google_id)->toBe('999');
});

test('el nombre y la foto se refrescan en cada ingreso', function () {
    User::factory()->create(['google_id' => '1234567890', 'name' => 'Viejo', 'avatar_url' => null]);

    volverDeGoogle('ana@ejemplo.com', nombre: 'Ana Nueva');
    $this->get(route('google.callback'));

    expect(User::sole())
        ->name->toBe('Ana Nueva')
        ->avatar_url->toBe('https://lh3.googleusercontent.com/a/foto');
});

test('si se cancela en Google vuelve al login sin crear a nadie', function () {
    $this->get(route('google.callback', ['error' => 'access_denied']))
        ->assertRedirect(route('login'));

    expect(User::count())->toBe(0);
});

test('si Google falla vuelve al login con el motivo', function () {
    Socialite::shouldReceive('driver->user')->andThrow(new RuntimeException('invalid_grant'));

    $this->get(route('google.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('errorDeIngreso');

    $this->assertGuest();
});

test('un pendiente no ve la biblioteca: va a la pantalla de espera', function () {
    $this->actingAs(User::factory()->pendiente()->create());

    $this->get('/')->assertRedirect(route('espera'));
    $this->get(route('espera'))
        ->assertOk()
        ->assertInertia(fn ($pagina) => $pagina->component('auth/Espera')->where('bloqueado', false));
});

test('un bloqueado ve que su acceso fue suspendido', function () {
    $this->actingAs(User::factory()->bloqueado()->create());

    $this->get('/')->assertRedirect(route('espera'));
    $this->get(route('espera'))
        ->assertInertia(fn ($pagina) => $pagina->where('bloqueado', true));
});

test('a un pendiente los pedidos de datos le dan 403, no una redirección', function () {
    $this->actingAs(User::factory()->pendiente()->create());

    $this->getJson('/')->assertForbidden();
});

test('un aprobado ve la biblioteca y la espera lo devuelve al inicio', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/')->assertOk();
    $this->get(route('espera'))->assertRedirect(route('inicio'));
});

test('cerrar sesión', function () {
    $this->actingAs(User::factory()->create());

    $this->post(route('logout'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('al frontend sólo viajan los datos del usuario que usa', function () {
    $this->actingAs(User::factory()->admin()->create(['name' => 'Ana']));

    $this->get('/')->assertInertia(fn ($pagina) => $pagina
        ->where('auth.user.name', 'Ana')
        ->where('auth.user.esAdmin', true)
        ->missing('auth.user.google_id')
        ->missing('auth.user.remember_token'));
});
