<?php

use App\Models\Lugar;
use App\Models\User;
use App\Notifications\CuentaEnEspera;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as UsuarioDeGoogle;

beforeEach(function () {
    Notification::fake();
    config(['puya.admin_emails' => ['jefa@tarpa.com']]);
    $this->admin = User::factory()->admin()->create(['email' => 'Admin@Tarpa.com']);
    $this->lugar = Lugar::factory()->create(['nombre' => 'Centro Palermo']);
});

/** A quiénes les llegó el aviso, en minúsculas y ordenados. */
function avisadosDe(): array
{
    $emails = [];

    foreach (Notification::sentNotifications()[AnonymousNotifiable::class] ?? [] as $porNotificable) {
        foreach ($porNotificable[CuentaEnEspera::class] ?? [] as $envio) {
            $emails[] = $envio['notifiable']->routes['mail'];
        }
    }

    sort($emails);

    return $emails;
}

function entrarConGoogle(string $email): void
{
    $cuenta = (new UsuarioDeGoogle)->setRaw(['email_verified' => true])->map([
        'id' => '777', 'email' => $email, 'name' => 'Beto de Google', 'avatar' => null,
    ]);
    config(['services.google.client_id' => 'id', 'services.google.client_secret' => 'secreto']);
    Socialite::shouldReceive('driver->user')->andReturn($cuenta);

    test()->get(route('google.callback'));
}

test('con email y clave, el aviso sale al confirmar el email, no al registrarse', function () {
    $this->post(route('register.store'), [
        'name' => 'Ana Pérez',
        'email' => 'ana@ejemplo.com',
        'password' => 'una-clave-larga',
        'password_confirmation' => 'una-clave-larga',
        'lugares' => [$this->lugar->id],
    ]);

    expect(avisadosDe())->toBe([]);

    $ana = User::where('email', 'ana@ejemplo.com')->sole();
    $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $ana->id, 'hash' => sha1($ana->email),
    ]));

    // A la admin de la base y a ADMIN_EMAILS, una vez cada una.
    expect(avisadosDe())->toBe(['admin@tarpa.com', 'jefa@tarpa.com']);

    Notification::assertSentOnDemand(CuentaEnEspera::class, function (CuentaEnEspera $aviso, array $canales, object $destino) use ($ana) {
        $mail = $aviso->toMail($destino);
        $texto = implode("\n", $mail->introLines);

        return $aviso->usuario->is($ana)
            && str_contains($mail->subject, 'Ana Pérez espera tu aprobación')
            && str_contains($texto, 'ana@ejemplo.com')
            && str_contains($texto, 'Centro Palermo')
            && $mail->actionUrl === route('admin.usuarios', ['estado' => User::ESTADO_PENDIENTE]);
    });
});

test('con Google, el aviso sale al entrar por primera vez', function () {
    entrarConGoogle('beto@ejemplo.com');

    expect(User::where('email', 'beto@ejemplo.com')->sole()->estado)->toBe(User::ESTADO_PENDIENTE)
        ->and(avisadosDe())->toBe(['admin@tarpa.com', 'jefa@tarpa.com']);

    // Volver a entrar mientras espera no repite el aviso.
    auth()->logout();
    entrarConGoogle('beto@ejemplo.com');

    expect(avisadosDe())->toHaveCount(2);
});

test('un email de ADMIN_EMAILS entra aprobado: no hay nada que avisar', function () {
    entrarConGoogle('jefa@tarpa.com');

    expect(User::where('email', 'jefa@tarpa.com')->sole()->esAdmin())->toBeTrue();
    Notification::assertNothingSent();
});

test('una cuenta ya aprobada que se une a Google no dispara el aviso', function () {
    User::factory()->sinConfirmar()->create(['email' => 'carla@ejemplo.com']);

    entrarConGoogle('carla@ejemplo.com');

    Notification::assertNothingSent();
});

test('un admin bloqueado no recibe el aviso', function () {
    User::factory()->admin()->bloqueado()->create(['email' => 'ex@tarpa.com']);

    entrarConGoogle('beto@ejemplo.com');

    expect(avisadosDe())->toBe(['admin@tarpa.com', 'jefa@tarpa.com']);
});

test('el nombre no puede meter un link en el mail del admin', function () {
    $tramposo = User::factory()->pendiente()->create([
        'name' => '[Aprobar acá](https://malo.example) **ya**',
        'email' => 'tram_poso@ejemplo.com',
    ]);

    $html = (string) (new CuentaEnEspera($tramposo))->toMail(new AnonymousNotifiable)->render();

    expect($html)->not->toContain('href="https://malo.example"')
        ->and($html)->toContain('[Aprobar acá](https://malo.example) **ya**')
        ->and($html)->toContain('tram_poso@ejemplo.com');
});
