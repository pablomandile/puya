<?php

use App\Models\Actividad;
use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\PlaylistCambio;
use App\Models\Script;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Deshacer y rehacer en una playlist, y el registro de actividad que lee el
 * superadmin.
 */

beforeEach(function () {
    $this->duenio = User::factory()->create(['name' => 'Dueña']);
    $this->otro = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
    $this->album = Album::factory()->create();
    $this->pistas = Pista::factory()->count(3)->for($this->album)->sequence(
        ['titulo' => 'Uno', 'numero' => 1],
        ['titulo' => 'Dos', 'numero' => 2],
        ['titulo' => 'Tres', 'numero' => 3],
    )->create();

    enLugar($this->duenio, $this->otro, $this->album);

    $this->playlist = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Para el viaje']);
    $this->playlist->agregar([$this->pistas[0]->id, $this->pistas[1]->id]);
    enLugar($this->playlist);
});

function titulos(Playlist $playlist): array
{
    return $playlist->items()->with('pista')->get()
        ->map(fn ($i) => $i->pista?->titulo ?? 'pausa')->all();
}

function ultimoCambio(Playlist $playlist): PlaylistCambio
{
    return $playlist->cambios()->latest('id')->firstOrFail();
}

/* ---------- Deshacer y rehacer ---------- */

test('agregar se deshace y se rehace', function () {
    $this->actingAs($this->duenio)
        ->post(route('playlists.agregar', $this->playlist), ['pistas' => [$this->pistas[2]->id]]);

    expect(titulos($this->playlist))->toBe(['Uno', 'Dos', 'Tres']);
    $cambio = ultimoCambio($this->playlist);
    expect($cambio->descripcion)->toBe('Agregó un tema');

    $this->actingAs($this->duenio)
        ->post(route('playlists.deshacer', $this->playlist), ['cambio' => $cambio->id])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Se deshizo: Agregó un tema.');

    expect(titulos($this->playlist))->toBe(['Uno', 'Dos']);

    $this->actingAs($this->duenio)
        ->post(route('playlists.rehacer', $this->playlist), ['cambio' => $cambio->id])
        ->assertRedirect();

    expect(titulos($this->playlist))->toBe(['Uno', 'Dos', 'Tres']);
});

test('un tema quitado vuelve con su id y desmarcado para quien lo tenía así', function () {
    $item = $this->playlist->items()->first();
    $this->otro->desmarcados()->attach($item->id, ['created_at' => now()]);

    $this->actingAs($this->duenio)->delete(route('playlists.quitar', [$this->playlist, $item]));
    expect(titulos($this->playlist))->toBe(['Dos']);

    $this->actingAs($this->duenio)
        ->post(route('playlists.deshacer', $this->playlist), ['cambio' => ultimoCambio($this->playlist)->id]);

    expect(titulos($this->playlist))->toBe(['Uno', 'Dos'])
        ->and($this->playlist->items()->first()->id)->toBe($item->id)
        ->and($this->otro->desmarcados()->whereKey($item->id)->exists())->toBeTrue();
});

test('deshacer un orden, una pausa, una división y un nombre', function () {
    [$uno, $dos] = $this->playlist->items()->pluck('id')->all();
    $como = fn () => $this->playlist->estado();
    $original = $como();

    $this->actingAs($this->duenio)->put(route('playlists.ordenar', $this->playlist), ['items' => [$dos, $uno]]);
    $this->actingAs($this->duenio)->post(route('playlists.agregarPausa', $this->playlist), ['segundos' => 90, 'despues_de' => $dos]);
    $this->actingAs($this->duenio)->post(route('playlists.dividir', [$this->playlist, $uno]), ['en' => 60]);
    $this->actingAs($this->duenio)->patch(route('playlists.update', $this->playlist), ['nombre' => 'Otro nombre']);

    expect($this->playlist->cambios()->pluck('descripcion')->all())->toBe([
        'Cambió el orden',
        'Agregó una pausa de 1:30',
        'Dividió «Uno» en el 1:00',
        'Le cambió el nombre (era «Para el viaje»)',
    ]);

    for ($i = 0; $i < 4; $i++) {
        $this->actingAs($this->duenio)
            ->post(route('playlists.deshacer', $this->playlist), ['cambio' => $this->playlist->paraDeshacer()->id])
            ->assertSessionHasNoErrors();
    }

    expect($como())->toBe($original)
        ->and($this->playlist->paraDeshacer())->toBeNull()
        ->and($this->playlist->cambios()->where('deshecho', true)->count())->toBe(4);
});

test('ordenar sin mover nada no queda en el historial', function () {
    $this->actingAs($this->duenio)
        ->put(route('playlists.ordenar', $this->playlist), ['items' => $this->playlist->items()->pluck('id')->all()]);

    expect($this->playlist->cambios()->count())->toBe(0)
        ->and(Actividad::query()->count())->toBe(0);
});

test('un cambio nuevo después de deshacer borra lo que se podía rehacer', function () {
    $this->actingAs($this->duenio)->post(route('playlists.agregar', $this->playlist), ['pistas' => [$this->pistas[2]->id]]);
    $this->actingAs($this->duenio)->post(route('playlists.deshacer', $this->playlist), ['cambio' => ultimoCambio($this->playlist)->id]);

    expect($this->playlist->paraRehacer())->not->toBeNull();

    $this->actingAs($this->duenio)->post(route('playlists.agregarPausa', $this->playlist), ['segundos' => 30]);

    expect($this->playlist->paraRehacer())->toBeNull()
        ->and($this->playlist->paraDeshacer()->descripcion)->toBe('Agregó una pausa de 0:30');
});

test('si el último cambio ya no es el del botón, no se deshace nada', function () {
    $this->actingAs($this->duenio)->post(route('playlists.agregar', $this->playlist), ['pistas' => [$this->pistas[2]->id]]);
    $viejo = ultimoCambio($this->playlist);
    // Mientras tanto, otra persona (o pestaña) agrega una pausa.
    $this->actingAs($this->duenio)->post(route('playlists.agregarPausa', $this->playlist), ['segundos' => 30]);

    $this->actingAs($this->duenio)
        ->post(route('playlists.deshacer', $this->playlist), ['cambio' => $viejo->id])
        ->assertSessionHasErrors('cambio');

    expect(titulos($this->playlist))->toBe(['Uno', 'Dos', 'Tres', 'pausa']);
});

test('deshace y rehace solo quien la edita; los demás no ven los botones', function () {
    $this->actingAs($this->duenio)->post(route('playlists.agregar', $this->playlist), ['pistas' => [$this->pistas[2]->id]]);
    $cambio = ultimoCambio($this->playlist);

    $this->actingAs($this->otro)
        ->post(route('playlists.deshacer', $this->playlist), ['cambio' => $cambio->id])
        ->assertForbidden();

    $this->actingAs($this->otro)->get(route('playlists.show', $this->playlist))
        ->assertInertia(fn (Assert $page) => $page->where('historial', null));

    $this->actingAs($this->duenio)->get(route('playlists.show', $this->playlist))
        ->assertInertia(fn (Assert $page) => $page
            ->where('historial.deshacer.id', $cambio->id)
            ->where('historial.deshacer.descripcion', 'Agregó un tema')
            ->where('historial.deshacer.autor', 'Dueña')
            ->where('historial.rehacer', null));
});

test('el historial recuerda los últimos cincuenta cambios', function () {
    for ($i = 0; $i < Playlist::CAMBIOS_QUE_SE_RECUERDAN + 3; $i++) {
        $this->playlist->cambiar($this->duenio, "Pausa {$i}", fn () => $this->playlist->agregarPausa(1));
    }

    expect($this->playlist->cambios()->count())->toBe(Playlist::CAMBIOS_QUE_SE_RECUERDAN)
        ->and($this->playlist->cambios()->orderBy('id')->value('descripcion'))->toBe('Pausa 3');
});

test('un tema cuyo álbum se borró no vuelve al deshacer', function () {
    $otroAlbum = Album::factory()->create();
    $suelta = Pista::factory()->for($otroAlbum)->create(['titulo' => 'Suelta']);
    $this->playlist->cambiar($this->duenio, 'Agregó', fn () => $this->playlist->agregar([$suelta->id]));
    $this->playlist->cambiar($this->duenio, 'Quitó', fn () => $this->playlist->items()->get()->last()->delete());
    $otroAlbum->delete();

    $this->actingAs($this->duenio)
        ->post(route('playlists.deshacer', $this->playlist), ['cambio' => ultimoCambio($this->playlist)->id])
        ->assertSessionHasNoErrors();

    expect(titulos($this->playlist))->toBe(['Uno', 'Dos']);
});

/* ---------- Registro de actividad ---------- */

test('los cambios a una playlist quedan en el registro, también deshacer', function () {
    $this->actingAs($this->duenio)->post(route('playlists.agregar', $this->playlist), ['album' => $this->album->id]);
    $this->actingAs($this->duenio)->post(route('playlists.deshacer', $this->playlist), ['cambio' => ultimoCambio($this->playlist)->id]);

    expect(Actividad::query()->orderBy('id')->get(['user_id', 'sujeto_tipo', 'sujeto_id', 'sujeto_nombre', 'descripcion'])->toArray())->toBe([
        ['user_id' => $this->duenio->id, 'sujeto_tipo' => 'playlist', 'sujeto_id' => $this->playlist->id, 'sujeto_nombre' => 'Para el viaje', 'descripcion' => "Agregó 3 temas de «{$this->album->titulo}»"],
        ['user_id' => $this->duenio->id, 'sujeto_tipo' => 'playlist', 'sujeto_id' => $this->playlist->id, 'sujeto_nombre' => 'Para el viaje', 'descripcion' => "Deshizo «Agregó 3 temas de «{$this->album->titulo}»»"],
    ]);
});

test('crear, renombrar y borrar una carpeta quedan en el registro', function () {
    $this->actingAs($this->duenio)->post(route('carpetas.store'), ['nombre' => 'Retiro']);
    $carpeta = Carpeta::sole();
    $this->actingAs($this->duenio)->patch(route('carpetas.update', $carpeta), ['nombre' => 'Retiro de enero']);
    $this->actingAs($this->duenio)->delete(route('carpetas.destroy', $carpeta));

    expect(Actividad::query()->orderBy('id')->pluck('descripcion')->all())->toBe([
        'Creó la carpeta',
        'Le cambió el nombre a «Retiro de enero»',
        'Borró la carpeta',
    ]);
});

test('las notas de un script se anotan una vez por rato, no por cada guardado', function () {
    $script = Script::factory()->for($this->duenio)->create();

    foreach (['a', 'ab', 'abc'] as $texto) {
        $this->actingAs($this->duenio)
            ->patchJson(route('scripts.update', $script), ['notas_inicio' => $texto])
            ->assertOk();
    }

    expect(Actividad::query()->pluck('descripcion')->all())->toBe(['Editó las notas']);

    $this->travel(20)->minutes();
    $this->actingAs($this->duenio)->patchJson(route('scripts.update', $script), ['notas_inicio' => 'abcd']);

    expect(Actividad::query()->count())->toBe(2);
});

test('aprobar y bloquear una cuenta quedan en el registro', function () {
    $pendiente = User::factory()->pendiente()->create(['name' => 'Nueva']);

    $this->actingAs($this->admin)->patch(route('admin.usuarios.estado', $pendiente), ['estado' => User::ESTADO_APROBADO]);
    $this->actingAs($this->admin)->patch(route('admin.usuarios.estado', $pendiente), ['estado' => User::ESTADO_BLOQUEADO]);

    expect(Actividad::query()->orderBy('id')->get(['user_id', 'sujeto_tipo', 'sujeto_nombre', 'descripcion'])->toArray())->toBe([
        ['user_id' => $this->admin->id, 'sujeto_tipo' => 'usuario', 'sujeto_nombre' => 'Nueva', 'descripcion' => 'Aprobó la cuenta'],
        ['user_id' => $this->admin->id, 'sujeto_tipo' => 'usuario', 'sujeto_nombre' => 'Nueva', 'descripcion' => 'Bloqueó la cuenta'],
    ]);
});

test('el registro lo lee solo el superadmin', function () {
    $adminDeCentro = User::factory()->adminDeCentro()->create();

    // Como todo lo del superadmin: para los demás, no existe.
    $this->actingAs($adminDeCentro)->get(route('admin.actividad'))->assertNotFound();
    $this->actingAs($this->duenio)->get(route('admin.actividad'))->assertNotFound();
    $this->actingAs($this->admin)->get(route('admin.actividad'))->assertOk();
});

test('el registro se filtra por persona y por tipo, y enlaza lo que todavía existe', function () {
    $this->actingAs($this->duenio)->post(route('playlists.agregar', $this->playlist), ['pistas' => [$this->pistas[2]->id]]);
    $this->actingAs($this->otro)->post(route('carpetas.store'), ['nombre' => 'De otro']);
    $borrada = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Se va']);
    $this->actingAs($this->duenio)->delete(route('playlists.destroy', $borrada));

    $this->actingAs($this->admin)->get(route('admin.actividad', ['usuario' => $this->duenio->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Actividad')
            ->has('lineas', 2)
            // Lo más nuevo arriba. La borrada ya no se enlaza, pero se nombra.
            ->where('lineas.0.nombre', 'Se va')
            ->where('lineas.0.url', null)
            ->where('lineas.1.nombre', 'Para el viaje')
            ->where('lineas.1.url', route('playlists.show', $this->playlist))
            ->where('lineas.1.usuario.name', 'Dueña')
            ->has('usuarios', 2));

    $this->actingAs($this->admin)->get(route('admin.actividad', ['tipo' => 'carpeta']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('lineas', 1)
            ->where('lineas.0.descripcion', 'Creó la carpeta'));
});
