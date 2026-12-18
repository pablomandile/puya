<?php

use App\Lugares\Habilitar;
use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\User;

beforeEach(function () {
    $this->duenio = User::factory()->create();
    $this->otro = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
    $this->album = Album::factory()->create();
    $this->pista = Pista::factory()->for($this->album)->create();

    // El otro va al lugar de prueba; el dueño, también.
    $this->lugar = enLugar($this->duenio, $this->otro);
});

/** Una carpeta del dueño con una sesión adentro, que tiene un tema del álbum. */
function carpetaConSesion(): array
{
    $carpeta = Carpeta::factory()->for(test()->duenio)->create(['nombre' => 'Retiro de enero']);
    $sesion = Playlist::factory()->for(test()->duenio)->create(['nombre' => 'Sesión 1', 'carpeta_id' => $carpeta->id]);
    $sesion->agregar([test()->pista->id]);

    return [$carpeta, $sesion];
}

/* ---------- Crear, renombrar, borrar ---------- */

test('cualquier aprobado crea una carpeta y va a su página', function () {
    $this->actingAs($this->otro)
        ->post(route('carpetas.store'), ['nombre' => 'Retiro de enero'])
        ->assertRedirect(route('carpetas.show', Carpeta::sole()))
        ->assertSessionHas('inertia.flash_data.toast.message', fn (string $m) => str_contains($m, 'solo vos y los administradores'));

    expect(Carpeta::sole())->user_id->toBe($this->otro->id)->nombre->toBe('Retiro de enero');
});

test('una playlist nace adentro de una carpeta que puedo editar, y no en una ajena', function () {
    [$carpeta] = carpetaConSesion();

    $this->actingAs($this->duenio)
        ->post(route('playlists.store'), ['nombre' => 'Sesión 2', 'carpeta_id' => $carpeta->id])
        ->assertRedirect();
    expect(Playlist::where('nombre', 'Sesión 2')->sole()->carpeta_id)->toBe($carpeta->id);

    $this->actingAs($this->otro)
        ->post(route('playlists.store'), ['nombre' => 'Intrusa', 'carpeta_id' => $carpeta->id])
        ->assertNotFound();
    expect(Playlist::where('nombre', 'Intrusa')->exists())->toBeFalse();
});

test('el dueño la renombra; otro coordinador no', function () {
    [$carpeta] = carpetaConSesion();
    enLugar($carpeta);

    $this->actingAs($this->otro)->patch(route('carpetas.update', $carpeta), ['nombre' => 'X'])->assertForbidden();
    $this->actingAs($this->duenio)->patch(route('carpetas.update', $carpeta), ['nombre' => 'Retiro de verano'])->assertRedirect();

    expect($carpeta->fresh()->nombre)->toBe('Retiro de verano');
});

test('borrar la carpeta deja sus playlists sueltas y sin lugares', function () {
    [$carpeta, $sesion] = carpetaConSesion();
    enLugar($carpeta);

    $this->actingAs($this->duenio)
        ->delete(route('carpetas.destroy', $carpeta))
        ->assertRedirect(route('inicio'))
        ->assertSessionHas('inertia.flash_data.toast.message', fn (string $m) => str_contains($m, 'quedó suelta'));

    expect(Carpeta::count())->toBe(0)
        ->and($sesion->fresh()->carpeta_id)->toBeNull()
        ->and($sesion->fresh()->lugares()->count())->toBe(0);

    // Suelta y privada: el otro ya no la ve.
    $this->actingAs($this->otro)->get(route('playlists.show', $sesion))->assertNotFound();
});

/* ---------- Meter y sacar playlists ---------- */

test('el dueño mete su playlist; al entrar pierde sus lugares propios', function () {
    $carpeta = Carpeta::factory()->for($this->duenio)->create();
    $suelta = Playlist::factory()->for($this->duenio)->create();
    enLugar($suelta);

    $this->actingAs($this->duenio)
        ->post(route('carpetas.ponerPlaylist', $carpeta), ['playlist_id' => $suelta->id])
        ->assertRedirect();

    expect($suelta->fresh()->carpeta_id)->toBe($carpeta->id)
        ->and($suelta->fresh()->lugares()->count())->toBe(0);
});

test('un coordinador no mete una playlist ajena ni mete nada en una carpeta ajena', function () {
    $carpetaAjena = Carpeta::factory()->for($this->duenio)->create();
    enLugar($carpetaAjena);
    $playlistAjena = Playlist::factory()->for($this->duenio)->create();
    enLugar($playlistAjena);

    $mia = Carpeta::factory()->for($this->otro)->create();
    $miPlaylist = Playlist::factory()->for($this->otro)->create();

    $this->actingAs($this->otro)
        ->post(route('carpetas.ponerPlaylist', $mia), ['playlist_id' => $playlistAjena->id])
        ->assertSessionHasErrors('playlist_id');
    $this->actingAs($this->otro)
        ->post(route('carpetas.ponerPlaylist', $carpetaAjena), ['playlist_id' => $miPlaylist->id])
        ->assertForbidden();

    expect($playlistAjena->fresh()->carpeta_id)->toBeNull()
        ->and($miPlaylist->fresh()->carpeta_id)->toBeNull();
});

test('un editor mete en una carpeta que ve una playlist que ve', function () {
    $editor = User::factory()->editor()->create();
    enLugar($editor);
    $carpeta = Carpeta::factory()->for($this->duenio)->create();
    enLugar($carpeta);
    $playlist = Playlist::factory()->for($this->otro)->create();
    enLugar($playlist);

    $this->actingAs($editor)
        ->post(route('carpetas.ponerPlaylist', $carpeta), ['playlist_id' => $playlist->id])
        ->assertRedirect();

    expect($playlist->fresh()->carpeta_id)->toBe($carpeta->id);
});

test('sacar una playlist la deja suelta y privada', function () {
    [$carpeta, $sesion] = carpetaConSesion();
    enLugar($carpeta);

    $this->actingAs($this->duenio)
        ->delete(route('carpetas.sacarPlaylist', [$carpeta, $sesion]))
        ->assertRedirect();

    expect($sesion->fresh()->carpeta_id)->toBeNull();
    $this->actingAs($this->otro)->get(route('playlists.show', $sesion))->assertNotFound();
});

test('no se saca por una carpeta una playlist que está en otra', function () {
    [$carpeta] = carpetaConSesion();
    $otraCarpeta = Carpeta::factory()->for($this->duenio)->create();
    $deLaOtra = Playlist::factory()->for($this->duenio)->create(['carpeta_id' => $otraCarpeta->id]);

    $this->actingAs($this->duenio)
        ->delete(route('carpetas.sacarPlaylist', [$carpeta, $deLaOtra]))
        ->assertNotFound();
});

/* ---------- Visibilidad ---------- */

test('una carpeta habilitada en mi lugar muestra sus playlists, y sus temas suenan', function () {
    [$carpeta, $sesion] = carpetaConSesion();

    $this->actingAs($this->admin)
        ->put(route('carpetas.lugares', $carpeta), ['lugares' => [$this->lugar->id]])
        ->assertRedirect();

    // En cascada, el álbum del tema de la sesión.
    expect($this->album->lugares()->pluck('lugares.id')->all())->toBe([$this->lugar->id]);

    $this->actingAs($this->otro)
        ->get(route('carpetas.show', $carpeta))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('carpetas/Show')
            ->where('carpeta.nombre', 'Retiro de enero')
            ->where('carpeta.editable', false)
            ->has('adentro', 1)
            ->where('adentro.0.nombre', 'Sesión 1')
            ->where('adentro.0.temas', 1)
            // El prop de la página no pisa la barra lateral.
            ->has('playlists', 1)
            ->has('carpetas', 1));

    $this->actingAs($this->otro)
        ->get(route('playlists.show', $sesion))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->where('playlist.carpeta.nombre', 'Retiro de enero')
            ->where('items.0.escuchable', true)
            ->where('lugares.puedeHabilitar', false));
});

test('si la carpeta no está en mi lugar no la veo, aunque la playlist hubiera estado habilitada', function () {
    [$carpeta, $sesion] = carpetaConSesion();
    // Un resto de antes de entrar a la carpeta: ya no cuenta.
    $sesion->lugares()->attach($this->lugar->id);

    $this->actingAs($this->otro)->get(route('carpetas.show', $carpeta))->assertNotFound();
    $this->actingAs($this->otro)->get(route('playlists.show', $sesion))->assertNotFound();

    $this->actingAs($this->otro)
        ->get(route('inicio'))
        ->assertInertia(fn ($p) => $p->has('playlists', 0)->has('carpetas', 0));
});

test('mi playlist en una carpeta ajena que no veo sigue siendo mía, suelta en la barra', function () {
    $carpetaAjena = Carpeta::factory()->for($this->otro)->create();
    $mia = Playlist::factory()->for($this->duenio)->create(['carpeta_id' => $carpetaAjena->id]);

    $this->actingAs($this->duenio)
        ->get(route('playlists.show', $mia))
        ->assertOk();

    $this->actingAs($this->duenio)
        ->get(route('inicio'))
        ->assertInertia(fn ($p) => $p
            ->has('carpetas', 0)
            ->where('playlists.0.id', $mia->id)
            ->where('playlists.0.carpeta', null));
});

test('la barra lateral recibe las carpetas, con sus playlists marcadas', function () {
    [$carpeta, $sesion] = carpetaConSesion();
    $suelta = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Suelta']);

    $this->actingAs($this->duenio)
        ->get(route('inicio'))
        ->assertInertia(fn ($p) => $p
            ->has('carpetas', 1)
            ->where('carpetas.0.id', $carpeta->id)
            ->where('carpetas.0.mia', true)
            ->where('carpetas.0.editable', true)
            ->where('carpetas.0.privada', true)
            ->where('playlists.0.id', $sesion->id)
            ->where('playlists.0.carpeta', $carpeta->id)
            ->where('playlists.1.id', $suelta->id)
            ->where('playlists.1.carpeta', null));
});

test('una playlist en una carpeta no se habilita sola: se habilita la carpeta', function () {
    [, $sesion] = carpetaConSesion();

    $this->actingAs($this->admin)
        ->put(route('playlists.lugares', $sesion), ['lugares' => [$this->lugar->id]])
        ->assertStatus(422);
});

/* ---------- Cascada ---------- */

test('un admin que mete una playlist en una carpeta habilitada suma sus álbumes', function () {
    $carpeta = Carpeta::factory()->for($this->duenio)->create();
    enLugar($carpeta);
    $playlist = Playlist::factory()->for($this->duenio)->create();
    $playlist->agregar([$this->pista->id]);

    $this->actingAs($this->admin)
        ->post(route('carpetas.ponerPlaylist', $carpeta), ['playlist_id' => $playlist->id])
        ->assertSessionHas('inertia.flash_data.toast.message', fn (string $m) => str_contains($m, 'Su álbum se habilitó'));

    expect($this->album->lugares()->count())->toBe(1);
});

test('si lo hace el dueño, los álbumes quedan como faltantes', function () {
    $carpeta = Carpeta::factory()->for($this->duenio)->create();
    enLugar($carpeta);
    $playlist = Playlist::factory()->for($this->duenio)->create();
    $playlist->agregar([$this->pista->id]);

    $this->actingAs($this->duenio)
        ->post(route('carpetas.ponerPlaylist', $carpeta), ['playlist_id' => $playlist->id])
        ->assertRedirect();

    expect($this->album->lugares()->count())->toBe(0)
        ->and(app(Habilitar::class)->faltantes($carpeta))->toBe(1);

    $this->actingAs($this->admin)->post(route('carpetas.lugares.completar', $carpeta))->assertRedirect();

    expect($this->album->lugares()->count())->toBe(1)
        ->and(app(Habilitar::class)->faltantes($carpeta))->toBe(0);
});

test('volver a guardar los mismos lugares de la carpeta no cascadea', function () {
    [$carpeta] = carpetaConSesion();
    enLugar($carpeta);

    $this->actingAs($this->admin)
        ->put(route('carpetas.lugares', $carpeta), ['lugares' => [$this->lugar->id]])
        ->assertRedirect();

    expect($this->album->lugares()->count())->toBe(0);
});

test('agregarle temas a una playlist de una carpeta habilitada (admin) los habilita donde la carpeta', function () {
    [$carpeta, $sesion] = carpetaConSesion();
    enLugar($carpeta);
    $nuevo = Album::factory()->create();
    $pista = Pista::factory()->for($nuevo)->create();

    $this->actingAs($this->admin)
        ->post(route('playlists.agregar', $sesion), ['pistas' => [$pista->id]])
        ->assertRedirect();

    expect($nuevo->lugares()->pluck('lugares.id')->all())->toBe([$this->lugar->id]);
});

/* ---------- El lugar ---------- */

test('la pestaña Carpetas del lugar guarda, y Playlists lista solo las sueltas', function () {
    [$carpeta, $sesion] = carpetaConSesion();
    $suelta = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Suelta']);

    $this->actingAs($this->admin)
        ->get(route('admin.lugares.show', $this->lugar))
        ->assertInertia(fn ($p) => $p
            ->component('admin/Lugar')
            ->has('opciones.carpetas', 1)
            ->has('opciones.playlists', 1)
            ->where('opciones.playlists.0.id', $suelta->id));

    $this->actingAs($this->admin)
        ->put(route('admin.lugares.habilitar', [$this->lugar, 'carpetas']), ['ids' => [$carpeta->id]])
        ->assertRedirect();

    expect($carpeta->lugares()->pluck('lugares.id')->all())->toBe([$this->lugar->id])
        ->and($this->album->lugares()->count())->toBe(1);

    $this->actingAs($this->otro)->get(route('playlists.show', $sesion))->assertOk();
});

test('al borrar un lugar se van sus carpetas habilitadas, no las carpetas', function () {
    [$carpeta] = carpetaConSesion();
    enLugar($carpeta);

    $this->actingAs($this->admin)->delete(route('admin.lugares.destroy', $this->lugar))->assertRedirect();

    expect(Lugar::count())->toBe(0)
        ->and($carpeta->fresh())->not->toBeNull()
        ->and($carpeta->lugares()->count())->toBe(0);
});
