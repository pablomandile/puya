<?php

use App\Catalogo\NormalizarImagen;
use App\Lugares\NormalizarLogo;
use App\Models\Album;
use App\Models\Fuente;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\User;
use App\Notifications\CuentaEnEspera;
use App\Nube\Lectores\LectorLocal;
use App\Nube\TraerPista;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Mp3DePrueba;

/**
 * Los arreglos de los hallazgos «bajos» del chequeo de seguridad.
 */

/** Un PNG de 1×1 de verdad, para tener bytes de imagen válidos. */
function pngChico(int $ancho = 1, int $alto = 1): string
{
    $imagen = imagecreatetruecolor($ancho, $alto);
    ob_start();
    imagepng($imagen);

    return (string) ob_get_clean();
}

/** Un PNG que en el encabezado dice medir $ancho × $alto, sin los píxeles. */
function pngQueDiceMedir(int $ancho, int $alto): string
{
    $ihdr = pack('NNCCCCC', $ancho, $alto, 8, 6, 0, 0, 0);

    return "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$ihdr.pack('N', crc32('IHDR'.$ihdr));
}

/* ---------- Cabeceras ---------- */

test('las respuestas de Laravel traen las cabeceras de seguridad', function () {
    $admin = User::factory()->admin()->create();
    Storage::fake('local');
    Storage::disk('local')->put('portadas/1.jpg', 'x');
    $album = Album::factory()->create(['portada' => 'portadas/1.jpg']);
    $lugar = Lugar::factory()->create(['logo' => 'lugares/l.png']);
    Storage::disk('local')->put('lugares/l.png', pngChico());

    foreach ([
        $this->get(route('login')),
        $this->actingAs($admin)->get(route('albums.portada', $album)),
        $this->get(route('lugares.logo', $lugar)),
    ] as $respuesta) {
        $respuesta->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');
    }
});

test('en producción se exige HTTPS por un año, sin tocar otros subdominios', function () {
    $this->app['env'] = 'production';

    $this->get(route('login'))->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

test('el .htaccess pone nosniff a lo estático que no pasa por PHP', function () {
    $htaccess = (string) file_get_contents(public_path('.htaccess'));

    expect($htaccess)->toContain('Header set X-Content-Type-Options "nosniff"')
        ->toContain('Header unset X-Powered-By');
});

/* ---------- Imágenes ---------- */

test('una carátula que GD no puede leer no se guarda tal cual', function () {
    expect(app(NormalizarImagen::class)(str_repeat('<script>no soy una imagen</script>', 200)))->toBeNull();
});

test('una imagen que dice ser gigante no se abre (no agota la memoria)', function () {
    $gigante = pngQueDiceMedir(20_000, 20_000);

    expect(app(NormalizarImagen::class)($gigante))->toBeNull()
        ->and(app(NormalizarLogo::class)($gigante))->toBeNull();
});

test('una imagen normal sigue saliendo como JPG o PNG', function () {
    expect(app(NormalizarImagen::class)(pngChico(600, 600)))->toStartWith("\xFF\xD8")
        ->and(app(NormalizarLogo::class)(pngChico(64, 64)))->toStartWith("\x89PNG");
});

/* ---------- Límites ---------- */

test('traer de la nube se frena después de 30 por minuto', function () {
    $usuario = User::factory()->create();
    $pista = Pista::factory()->for(Album::factory())->create();
    enLugar($usuario, $pista->album);

    foreach (range(1, 30) as $i) {
        expect($this->actingAs($usuario)->postJson(route('pistas.traer', $pista))->status())->not->toBe(429);
    }

    $this->actingAs($usuario)->postJson(route('pistas.traer', $pista))->assertStatus(429);
});

test('el login se frena después de 20 intentos por minuto desde una IP, aunque cambie el email', function () {
    foreach (range(1, 20) as $i) {
        $this->post(route('login.store'), ['email' => "nadie{$i}@ejemplo.com", 'password' => 'mal-mal-mal'])
            ->assertStatus(302);
    }

    $this->post(route('login.store'), ['email' => 'otro@ejemplo.com', 'password' => 'mal-mal-mal'])->assertStatus(429);
});

/* ---------- Olvidé mi contraseña ---------- */

test('«olvidé mi contraseña» contesta lo mismo exista o no la cuenta', function () {
    Notification::fake();
    $ana = User::factory()->create(['email' => 'ana@ejemplo.com']);

    $existe = $this->post(route('password.email'), ['email' => 'ana@ejemplo.com']);
    $noExiste = $this->post(route('password.email'), ['email' => 'nadie@ejemplo.com']);

    foreach ([$existe, $noExiste] as $respuesta) {
        $respuesta->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', __(Password::RESET_LINK_SENT));
    }

    Notification::assertSentTo($ana, ResetPassword::class);
    Notification::assertSentTimes(ResetPassword::class, 1);

    // El «esperá antes de pedir otro» sólo le pasa a un email que existe: tampoco se nota.
    $this->post(route('password.email'), ['email' => 'ana@ejemplo.com'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', __(Password::RESET_LINK_SENT));
});

/* ---------- Aprobar ---------- */

test('no se aprueba a quien cambió sus lugares mientras el admin lo revisaba', function () {
    $admin = User::factory()->admin()->create();
    [$a, $b] = Lugar::factory()->count(2)->create();
    $pendiente = User::factory()->pendiente()->create();
    $pendiente->lugares()->sync([$b->id]);

    // El admin estaba viendo [$a]; mientras tanto, la persona eligió [$b].
    $this->actingAs($admin)
        ->patch(route('admin.usuarios.estado', $pendiente), ['estado' => 'aprobado', 'lugares_vistos' => [$a->id]])
        ->assertInertiaFlash('toast.type', 'error');
    expect($pendiente->fresh()->estado)->toBe(User::ESTADO_PENDIENTE);

    $this->actingAs($admin)
        ->patch(route('admin.usuarios.estado', $pendiente), ['estado' => 'aprobado', 'lugares_vistos' => [$b->id]])
        ->assertInertiaFlash('toast.type', 'success');
    expect($pendiente->fresh()->estado)->toBe(User::ESTADO_APROBADO);
});

test('bloquear o aprobar sin mandar los lugares sigue andando', function () {
    $admin = User::factory()->admin()->create();
    $ana = User::factory()->pendiente()->create();

    $this->actingAs($admin)->patch(route('admin.usuarios.estado', $ana), ['estado' => 'aprobado']);
    expect($ana->fresh()->estado)->toBe(User::ESTADO_APROBADO);

    $this->actingAs($admin)->patch(route('admin.usuarios.estado', $ana), ['estado' => 'bloqueado']);
    expect($ana->fresh()->estado)->toBe(User::ESTADO_BLOQUEADO);
});

/* ---------- Temporales ---------- */

test('una copia temporal recién traída no la borra el barrido aunque rclone le deje la fecha vieja', function () {
    Storage::fake('local');
    $nube = sys_get_temp_dir().'/puya-nube-'.uniqid();
    File::ensureDirectoryExists($nube.'/CD');
    copy(Mp3DePrueba::crear(['title' => 'Vidala'])->getRealPath(), $nube.'/CD/01.mp3');

    $fuente = Fuente::create(['nombre' => 'Nube', 'tipo' => Fuente::TIPO_LOCAL, 'ruta' => $nube]);
    $this->actingAs(User::factory()->admin()->create())
        ->postJson(route('admin.nube.importar', $fuente), ['carpeta' => 'CD'])->assertOk();
    $pista = Pista::query()->sole();

    // Como rclone: la copia sale con la fecha que tiene en la nube.
    app()->bind(LectorLocal::class, fn () => new class extends LectorLocal
    {
        public function traer(string $raiz, string $ruta, string $destino): bool
        {
            $ok = parent::traer($raiz, $ruta, $destino);
            touch($destino, time() - 3 * 365 * 86400);

            return $ok;
        }
    });

    expect(app(TraerPista::class)->temporal($pista))->toBe(TraerPista::LISTO);

    app(TraerPista::class)->barrerTemporalesViejos();

    expect($pista->tieneTemporal())->toBeTrue();

    File::deleteDirectory($nube);
});

/* ---------- Restablecer la clave ---------- */

test('confirmar el email restableciendo la clave avisa a los admins como el link de confirmación', function () {
    Notification::fake();
    User::factory()->admin()->create(['email' => 'admin@ejemplo.com']);
    $ana = User::factory()->pendiente()->sinConfirmar()->conClave()->create(['email' => 'ana@ejemplo.com']);

    $this->post(route('password.update'), [
        'token' => Password::broker()->createToken($ana),
        'email' => 'ana@ejemplo.com',
        'password' => 'clave-nueva-larga',
        'password_confirmation' => 'clave-nueva-larga',
    ])->assertRedirect(route('login'));

    expect($ana->fresh()->email_verified_at)->not->toBeNull();
    Notification::assertSentOnDemand(CuentaEnEspera::class);
});
