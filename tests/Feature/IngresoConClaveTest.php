<?php

use App\Models\Lugar;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as UsuarioDeGoogle;

beforeEach(function () {
    config(['puya.admin_emails' => ['admin@tarpa.com']]);
    $this->centro = Lugar::factory()->create(['nombre' => 'Centro Palermo']);
    $this->anexo = Lugar::factory()->anexo()->create(['nombre' => 'Anexo Tigre']);
});

function registrarse(array $datos = []): TestResponse
{
    return test()->post(route('register.store'), $datos + [
        'name' => 'Ana Pérez',
        'email' => 'Ana@Ejemplo.com',
        'password' => 'una-clave-larga',
        'password_confirmation' => 'una-clave-larga',
        'lugares' => [test()->centro->id, test()->anexo->id],
    ]);
}

function linkDeConfirmacion(User $usuario): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $usuario->id,
        'hash' => sha1($usuario->email),
    ]);
}

/* ---------- Registro ---------- */

test('la página de registro trae los lugares para elegir', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('auth/Registro')
            ->has('lugares', 2)
            ->where('lugares.0.nombre', 'Centro Palermo')
            ->where('lugares.1.tipo', 'anexo'));
});

test('registrarse crea un coordinador pendiente, con sus lugares, y pide confirmar el email', function () {
    Notification::fake();

    registrarse()->assertRedirect('/');

    $usuario = User::sole();
    expect($usuario->email)->toBe('ana@ejemplo.com')
        ->and($usuario->superadmin)->toBeFalse()
        ->and($usuario->lugares->pluck('pivot.rol')->unique()->all())->toBe([User::ROL_COORDINADOR])
        ->and($usuario->estado)->toBe(User::ESTADO_PENDIENTE)
        ->and($usuario->email_verified_at)->toBeNull()
        ->and($usuario->google_id)->toBeNull()
        ->and(Hash::check('una-clave-larga', (string) $usuario->password))->toBeTrue()
        ->and($usuario->idsDeLugares())->toEqualCanonicalizing([$this->centro->id, $this->anexo->id]);

    Notification::assertSentTo($usuario, VerifyEmail::class);

    // Sin confirmar, ni siquiera llega a la espera.
    $this->get('/')->assertRedirect(route('verification.notice'));
    $this->get(route('espera'))->assertRedirect(route('verification.notice'));
    $this->get(route('verification.notice'))->assertOk()->assertInertia(fn ($p) => $p->component('auth/ConfirmarEmail'));
});

test('con el email confirmado queda esperando que un admin lo apruebe', function () {
    registrarse();
    $usuario = User::sole();

    $this->get(linkDeConfirmacion($usuario))->assertRedirect();

    expect($usuario->fresh()->email_verified_at)->not->toBeNull();
    $this->get('/')->assertRedirect(route('espera'));
    $this->get(route('espera'))->assertInertia(fn ($p) => $p
        ->component('auth/Espera')
        ->where('bloqueado', false)
        ->has('lugares', 2)
        ->where('misLugares', fn ($ids) => count($ids) === 2));
});

test('mientras espera puede cambiar sus lugares; después ya no', function () {
    $usuario = User::factory()->pendiente()->conClave()->create();

    $this->actingAs($usuario)->put(route('espera.lugares'), ['lugares' => [$this->anexo->id]])->assertRedirect();
    expect($usuario->idsDeLugares())->toBe([$this->anexo->id]);

    $usuario->update(['estado' => User::ESTADO_APROBADO]);
    $this->actingAs($usuario)->put(route('espera.lugares'), ['lugares' => []])->assertForbidden();
});

test('el registro valida: lugares obligatorios si hay, email único y clave confirmada', function () {
    User::factory()->create(['email' => 'ana@ejemplo.com']);

    registrarse(['lugares' => [], 'password_confirmation' => 'otra'])
        ->assertSessionHasErrors(['lugares', 'email', 'password']);

    expect(User::count())->toBe(1);
});

test('sin lugares cargados, el registro no los pide', function () {
    Lugar::query()->delete();

    registrarse(['lugares' => null])->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'ana@ejemplo.com')->exists())->toBeTrue();
});

test('un email de ADMIN_EMAILS no es admin al registrarse, sólo al confirmarlo', function () {
    registrarse(['email' => 'admin@tarpa.com']);
    $usuario = User::sole();

    expect($usuario->esAdmin())->toBeFalse()
        ->and($usuario->estado)->toBe(User::ESTADO_PENDIENTE);

    $this->get(linkDeConfirmacion($usuario));

    expect($usuario->fresh()->esAdmin())->toBeTrue();
});

/* ---------- Entrar ---------- */

test('el login tiene el formulario y el botón de Google', function () {
    config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secreto']);

    $this->get(route('login'))->assertOk()->assertInertia(fn ($p) => $p
        ->component('auth/Login')
        ->where('googleConfigurado', true));
});

test('se entra con email y contraseña', function () {
    $usuario = User::factory()->conClave()->create(['email' => 'ana@ejemplo.com']);
    enLugar($usuario);

    $this->post(route('login.store'), ['email' => 'ANA@ejemplo.com', 'password' => 'una-clave-larga'])
        ->assertRedirect('/');

    $this->assertAuthenticatedAs($usuario);
    $this->get('/')->assertOk();
});

test('con la contraseña mal no entra, y después de varios intentos se frena', function () {
    User::factory()->conClave()->create(['email' => 'ana@ejemplo.com']);

    $this->post(route('login.store'), ['email' => 'ana@ejemplo.com', 'password' => 'otra'])
        ->assertSessionHasErrors(['email' => 'El email o la contraseña no son correctos.']);
    $this->assertGuest();

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('login.store'), ['email' => 'ana@ejemplo.com', 'password' => 'otra']);
    }

    $this->post(route('login.store'), ['email' => 'ana@ejemplo.com', 'password' => 'una-clave-larga'])
        ->assertStatus(429);
    $this->assertGuest();
});

test('quien entró sólo con Google no tiene contraseña: con una cualquiera no entra', function () {
    User::factory()->create(['email' => 'ana@ejemplo.com', 'password' => null]);

    $this->post(route('login.store'), ['email' => 'ana@ejemplo.com', 'password' => ''])->assertSessionHasErrors('password');
    $this->post(route('login.store'), ['email' => 'ana@ejemplo.com', 'password' => 'cualquiera'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('olvidé mi contraseña: llega el link y con él se pone una nueva', function () {
    Notification::fake();
    // Entraba sólo con Google: así también se arma una contraseña.
    $usuario = User::factory()->create(['email' => 'ana@ejemplo.com', 'password' => null]);

    $this->post(route('password.email'), ['email' => 'ana@ejemplo.com'])->assertSessionHas('status');

    $token = null;
    Notification::assertSentTo($usuario, ResetPassword::class, function (ResetPassword $n) use (&$token) {
        $token = $n->token;

        return true;
    });

    $this->get(route('password.reset', ['token' => $token, 'email' => 'ana@ejemplo.com']))
        ->assertInertia(fn ($p) => $p->component('auth/NuevaClave')->where('email', 'ana@ejemplo.com'));

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'ana@ejemplo.com',
        'password' => 'clave-nueva-larga',
        'password_confirmation' => 'clave-nueva-larga',
    ])->assertRedirect(route('login'));

    expect(Hash::check('clave-nueva-larga', (string) $usuario->fresh()->password))->toBeTrue();
});

/* ---------- Unir con Google ---------- */

function volverDeGooglePara(string $email): void
{
    $cuenta = (new UsuarioDeGoogle)->setRaw(['email_verified' => true])->map([
        'id' => '999', 'email' => $email, 'name' => 'Ana de Google', 'avatar' => null,
    ]);
    config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secreto']);
    Socialite::shouldReceive('driver->user')->andReturn($cuenta);
}

test('una cuenta con el email sin confirmar pierde la contraseña al entrar con Google', function () {
    // Alguien se registró con el email de Ana y nunca lo confirmó.
    $impostor = User::factory()->pendiente()->sinConfirmar()->conClave('clave-del-impostor')->create(['email' => 'ana@ejemplo.com']);

    volverDeGooglePara('ana@ejemplo.com');
    $this->get(route('google.callback'));

    $cuenta = $impostor->fresh();
    expect($cuenta->password)->toBeNull()
        ->and($cuenta->google_id)->toBe('999')
        ->and($cuenta->email_verified_at)->not->toBeNull();

    auth()->logout();
    $this->post(route('login.store'), ['email' => 'ana@ejemplo.com', 'password' => 'clave-del-impostor']);
    $this->assertGuest();
});

test('una cuenta con el email confirmado conserva su contraseña al unirse a Google', function () {
    $usuario = User::factory()->conClave()->create(['email' => 'ana@ejemplo.com']);

    volverDeGooglePara('ana@ejemplo.com');
    $this->get(route('google.callback'));

    expect(Hash::check('una-clave-larga', (string) $usuario->fresh()->password))->toBeTrue();
});

/* ---------- Emails parecidos y sesiones (seguridad) ---------- */

function sesionAbiertaDe(User $usuario): void
{
    DB::table('sessions')->insert([
        'id' => Str::random(40), 'user_id' => $usuario->id, 'ip_address' => '10.0.0.1',
        'user_agent' => 'impostor', 'payload' => '', 'last_activity' => time(),
    ]);
}

test('el registro no acepta emails con acentos: MySQL los confunde con el de otra persona', function () {
    registrarse(['email' => 'ana@gmaíl.com'])->assertSessionHasErrors('email');

    expect(User::count())->toBe(0);
});

test('entrar con Google no se une a una cuenta de un email parecido pero distinto', function () {
    // Una fila vieja, de antes de exigir ASCII: para MySQL es «igual» a ana@gmail.com.
    $parecida = User::factory()->conClave('clave-del-impostor')->create(['email' => 'ana@gmaíl.com']);

    volverDeGooglePara('ana@gmail.com');
    $this->get(route('google.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('errorDeIngreso');

    $this->assertGuest();
    expect(User::count())->toBe(1)
        ->and($parecida->fresh()->google_id)->toBeNull()
        ->and(Hash::check('clave-del-impostor', (string) $parecida->fresh()->password))->toBeTrue();
});

test('si Google no confirmó el email no se entra ni se une nada', function () {
    $existente = User::factory()->pendiente()->sinConfirmar()->conClave()->create(['email' => 'ana@ejemplo.com']);

    $cuenta = (new UsuarioDeGoogle)->setRaw(['email_verified' => false])->map([
        'id' => '999', 'email' => 'ana@ejemplo.com', 'name' => 'Ana', 'avatar' => null,
    ]);
    config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secreto']);
    Socialite::shouldReceive('driver->user')->andReturn($cuenta);

    $this->get(route('google.callback'))->assertSessionHas('errorDeIngreso');

    $this->assertGuest();
    expect(User::count())->toBe(1)
        ->and($existente->fresh()->google_id)->toBeNull()
        ->and($existente->fresh()->password)->not->toBeNull();
});

test('cuando Google le saca la cuenta a un impostor, sus sesiones abiertas se cortan', function () {
    config(['session.driver' => 'database']);
    $impostor = User::factory()->pendiente()->sinConfirmar()->conClave()->create(['email' => 'ana@ejemplo.com', 'remember_token' => 'viejo']);
    sesionAbiertaDe($impostor);

    volverDeGooglePara('ana@ejemplo.com');
    $this->get(route('google.callback'));

    expect(DB::table('sessions')->where('user_agent', 'impostor')->exists())->toBeFalse()
        ->and($impostor->fresh()->remember_token)->not->toBe('viejo');
});

test('restablecer la contraseña corta las sesiones que había abiertas', function () {
    config(['session.driver' => 'database']);
    $usuario = User::factory()->conClave()->create(['email' => 'ana@ejemplo.com', 'remember_token' => 'viejo']);
    sesionAbiertaDe($usuario);

    $token = Password::broker()->createToken($usuario);

    $this->post(route('password.update'), [
        'token' => $token,
        'email' => 'ana@ejemplo.com',
        'password' => 'clave-nueva-larga',
        'password_confirmation' => 'clave-nueva-larga',
    ])->assertRedirect(route('login'));

    expect(DB::table('sessions')->where('user_id', $usuario->id)->exists())->toBeFalse()
        ->and($usuario->fresh()->remember_token)->not->toBe('viejo');
});

/* ---------- Aprobar ---------- */

test('el admin no puede aprobar a quien no confirmó su email', function () {
    $admin = User::factory()->admin()->create();
    $sinConfirmar = User::factory()->pendiente()->sinConfirmar()->conClave()->create();

    $this->actingAs($admin)
        ->patch(route('admin.usuarios.estado', $sinConfirmar), ['estado' => 'aprobado'])
        ->assertSessionHas('inertia.flash_data.toast.message', 'Todavía no confirmó su email.');

    expect($sinConfirmar->fresh()->estado)->toBe(User::ESTADO_PENDIENTE);
});

test('la lista de usuarios muestra lugares y si confirmó el email, y el admin los cambia', function () {
    $admin = User::factory()->admin()->create(['name' => 'Aaa admin']);
    $ana = User::factory()->pendiente()->sinConfirmar()->conClave()->create(['name' => 'Ana']);
    $ana->lugares()->attach($this->centro);

    $this->actingAs($admin)->get(route('admin.usuarios'))
        ->assertInertia(fn ($p) => $p
            ->has('lugares', 2)
            ->where('usuarios.0.name', 'Ana')
            ->where('usuarios.0.confirmado', false)
            ->where('usuarios.0.conGoogle', false)
            ->where('usuarios.0.lugares', [['id' => $this->centro->id, 'rol' => User::ROL_COORDINADOR]]));

    $this->actingAs($admin)
        ->put(route('admin.usuarios.lugares', $ana), ['lugares' => [$this->anexo->id]])
        ->assertRedirect();

    expect($ana->idsDeLugares())->toBe([$this->anexo->id]);
});

test('las pantallas de ingreso tienen sus URLs en castellano', function () {
    expect(route('register', absolute: false))->toBe('/registro')
        ->and(route('password.request', absolute: false))->toBe('/olvide-mi-clave')
        ->and(route('password.reset', ['token' => 'x'], absolute: false))->toBe('/nueva-clave/x')
        ->and(route('verification.notice', absolute: false))->toBe('/confirmar-email');
});

/* ---------- Límite de pedidos ---------- */

test('el registro se frena después de 5 por hora desde la misma IP', function () {
    Notification::fake();

    foreach (range(1, 5) as $i) {
        registrarse(['email' => "ana{$i}@ejemplo.com"])->assertRedirect();
        auth()->logout();
    }

    registrarse(['email' => 'ana6@ejemplo.com'])->assertStatus(429);
    expect(User::count())->toBe(5);
});

test('olvidé mi contraseña se frena: 3 por hora por email y 5 por IP', function () {
    Notification::fake();
    User::factory()->create(['email' => 'ana@ejemplo.com']);

    foreach (range(1, 3) as $i) {
        $this->post(route('password.email'), ['email' => 'ana@ejemplo.com'])->assertRedirect();
    }
    $this->post(route('password.email'), ['email' => 'ana@ejemplo.com'])->assertStatus(429);

    // Por IP: dos más con otros emails llegan a 5; la sexta ya no.
    $this->post(route('password.email'), ['email' => 'otro1@ejemplo.com'])->assertRedirect();
    $this->post(route('password.email'), ['email' => 'otro2@ejemplo.com'])->assertRedirect();
    $this->post(route('password.email'), ['email' => 'otro3@ejemplo.com'])->assertStatus(429);
});

test('entrar a las páginas de ingreso no gasta el límite', function () {
    foreach (range(1, 10) as $i) {
        $this->get(route('register'))->assertOk();
    }
});
