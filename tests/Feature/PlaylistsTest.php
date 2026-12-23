<?php

use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;

beforeEach(function () {
    $this->duenio = User::factory()->create();
    $this->otro = User::factory()->create();
    $this->admin = User::factory()->admin()->create();
    $this->album = Album::factory()->create();
    $this->pistas = Pista::factory()->count(3)->for($this->album)->sequence(
        ['titulo' => 'Uno', 'numero' => 1],
        ['titulo' => 'Dos', 'numero' => 2],
        ['titulo' => 'Tres', 'numero' => 3],
    )->create();

    // Los dos van al mismo lugar, donde está habilitado el álbum.
    enLugar($this->duenio, $this->otro, $this->album);
});

/** Una playlist del dueño con las tres pistas, en orden, habilitada en el lugar de los dos. */
function playlistConTemas(): Playlist
{
    $playlist = Playlist::factory()->for(test()->duenio)->create(['nombre' => 'Para el viaje']);
    $playlist->agregar(test()->pistas->modelKeys());
    enLugar($playlist);

    return $playlist;
}

function titulosDe(Playlist $playlist): array
{
    return $playlist->items()->with('pista')->get()->pluck('pista.titulo')->all();
}

/* ---------- Crear y ver ---------- */

test('cualquier aprobado crea una playlist y queda en la suya', function () {
    $this->actingAs($this->otro)
        ->post(route('playlists.store'), ['nombre' => 'Mis zambas'])
        ->assertRedirect(route('playlists.show', Playlist::sole()));

    expect(Playlist::sole()->user_id)->toBe($this->otro->id);
});

test('crear con temas (desde el menú de un tema) los agrega y vuelve', function () {
    $this->actingAs($this->otro)
        ->from(route('albums.show', $this->album))
        ->post(route('playlists.store'), ['nombre' => 'Nueva', 'pistas' => [$this->pistas[2]->id, $this->pistas[0]->id]])
        ->assertRedirect(route('albums.show', $this->album));

    expect(titulosDe(Playlist::sole()))->toBe(['Tres', 'Uno']);
});

test('un pendiente no crea ni ve playlists', function () {
    $playlist = playlistConTemas();
    $pendiente = User::factory()->pendiente()->create();

    $this->actingAs($pendiente)->post(route('playlists.store'), ['nombre' => 'X'])->assertRedirect(route('espera'));
    $this->actingAs($pendiente)->get(route('playlists.show', $playlist))->assertRedirect(route('espera'));
});

test('habilitada en su lugar: otro la ve y la escucha, pero no la edita', function () {
    $playlist = playlistConTemas();

    $this->actingAs($this->otro)
        ->get(route('playlists.show', $playlist))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('playlists/Show')
            ->where('playlist.nombre', 'Para el viaje')
            ->where('playlist.autor', $this->duenio->name)
            ->where('playlist.editable', false)
            ->where('playlist.mia', false)
            ->has('items', 3)
            ->where('items.0.titulo', 'Uno')
            ->where('items.0.marcada', true)
            ->where('items.0.escuchable', true)
            ->where('items.0.album.id', $this->album->id)
            ->where('lugares.seVeEn', ['Lugar de prueba'])
            ->where('lugares.puedeHabilitar', false));
});

test('una playlist nueva la ven solo su dueño y el superadmin, y se lo avisa', function () {
    $this->actingAs($this->duenio)
        ->post(route('playlists.store'), ['nombre' => 'Privada'])
        ->assertSessionHas('inertia.flash_data.toast.message', fn (string $m) => str_contains($m, 'La ven solo vos y el superadmin'));

    $playlist = Playlist::sole();

    $this->actingAs($this->duenio)->get(route('playlists.show', $playlist))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->where('lugares.seVeEn', []));
    $this->actingAs($this->admin)->get(route('playlists.show', $playlist))->assertOk();

    // El otro, aunque esté en el mismo lugar, no la ve hasta que un admin la habilite.
    $this->actingAs($this->otro)->get(route('playlists.show', $playlist))->assertNotFound();
    $this->actingAs($this->otro)->get(route('inicio'))->assertInertia(fn ($p) => $p->has('playlists', 0));
    $this->actingAs($this->duenio)->get(route('inicio'))->assertInertia(fn ($p) => $p->where('playlists.0.privada', true));
});

test('un admin no recibe el aviso de privada', function () {
    $this->actingAs($this->admin)
        ->post(route('playlists.store'), ['nombre' => 'De admin'])
        ->assertSessionHas('inertia.flash_data.toast.message', 'Se creó la playlist «De admin».');
});

test('un tema de un álbum que no está en sus lugares aparece pero no suena', function () {
    $playlist = playlistConTemas();
    $ajeno = Pista::factory()->for(Album::factory()->state(['portada' => 'portadas/ajena.jpg']))->create(['titulo' => 'Ajena']);
    $playlist->agregar([$ajeno->id]);

    $this->actingAs($this->otro)
        ->get(route('playlists.show', $playlist))
        ->assertInertia(fn ($p) => $p
            ->where('items.3.titulo', 'Ajena')
            ->where('items.3.escuchable', false)
            ->where('items.0.escuchable', true)
            // Su carátula no va al mosaico: le daría 404.
            ->where('playlist.portadas', fn ($portadas) => collect($portadas)
                ->doesntContain(fn ($url) => str_contains($url, "albums/{$ajeno->album_id}/"))));

    $this->actingAs($this->otro)->get(route('pistas.audio', $ajeno))->assertNotFound();
});

test('no se pueden sumar temas ni álbumes que uno no ve', function () {
    $playlist = Playlist::factory()->for($this->duenio)->create();
    $otroAlbum = Album::factory()->create();
    $ajena = Pista::factory()->for($otroAlbum)->create();

    $this->actingAs($this->duenio)
        ->post(route('playlists.agregar', $playlist), ['pistas' => [$ajena->id]])
        ->assertSessionHasErrors('pistas');
    $this->actingAs($this->duenio)
        ->post(route('playlists.agregar', $playlist), ['album' => $otroAlbum->id])
        ->assertNotFound();

    expect($playlist->items()->count())->toBe(0);
});

test('un editor edita la playlist de otro que ve, pero no una que no ve', function () {
    $editor = User::factory()->editor()->create();
    enLugar($editor);
    $habilitada = playlistConTemas();
    $privada = Playlist::factory()->for($this->duenio)->create();

    $this->actingAs($editor)->patch(route('playlists.update', $habilitada), ['nombre' => 'Editada'])->assertRedirect();
    $this->actingAs($editor)->patch(route('playlists.update', $privada), ['nombre' => 'X'])->assertNotFound();

    expect($habilitada->fresh()->nombre)->toBe('Editada');
});

test('si un admin suma temas a una playlist habilitada, sus álbumes se habilitan en esos lugares', function () {
    $playlist = playlistConTemas();
    $nuevo = Album::factory()->create();
    $pista = Pista::factory()->for($nuevo)->create();

    $this->actingAs($this->admin)
        ->post(route('playlists.agregar', $playlist), ['pistas' => [$pista->id]])
        ->assertSessionHas('inertia.flash_data.toast.message', fn (string $m) => str_contains($m, 'Su álbum se habilitó'));

    expect($nuevo->lugares()->pluck('nombre')->all())->toBe(['Lugar de prueba']);
});

test('la barra lateral recibe las playlists: las mías primero', function () {
    enLugar(Playlist::factory()->for($this->otro)->create(['nombre' => 'Aaa de otro']));
    Playlist::factory()->for($this->otro)->create(['nombre' => 'Privada de otro']);
    Playlist::factory()->for($this->duenio)->create(['nombre' => 'Zzz mía']);

    $this->actingAs($this->duenio)
        ->get(route('inicio'))
        ->assertInertia(fn ($p) => $p
            ->has('playlists', 2)
            ->where('playlists.0.nombre', 'Zzz mía')
            ->where('playlists.0.mia', true)
            ->where('playlists.0.editable', true)
            ->where('playlists.1.nombre', 'Aaa de otro')
            ->where('playlists.1.editable', false));
});

/* ---------- Editar: el dueño o un admin ---------- */

test('otro usuario no puede cambiarle nada', function () {
    $playlist = playlistConTemas();
    $item = $playlist->items()->first();

    $this->actingAs($this->otro);
    $this->patch(route('playlists.update', $playlist), ['nombre' => 'Mía'])->assertForbidden();
    $this->post(route('playlists.agregar', $playlist), ['pistas' => [$this->pistas[0]->id]])->assertForbidden();
    $this->delete(route('playlists.quitar', [$playlist, $item]))->assertForbidden();
    $this->put(route('playlists.ordenar', $playlist), ['items' => $playlist->items()->pluck('id')->reverse()->values()->all()])->assertForbidden();
    $this->delete(route('playlists.destroy', $playlist))->assertForbidden();

    expect($playlist->fresh()->nombre)->toBe('Para el viaje')
        ->and(titulosDe($playlist))->toBe(['Uno', 'Dos', 'Tres']);
});

test('el dueño la renombra y un admin también', function () {
    $playlist = playlistConTemas();

    $this->actingAs($this->duenio)->patch(route('playlists.update', $playlist), ['nombre' => 'Viaje largo'])->assertRedirect();
    $this->actingAs($this->admin)->patch(route('playlists.update', $playlist), ['nombre' => 'Viaje corto', 'descripcion' => 'Para la ruta'])->assertRedirect();

    expect($playlist->fresh())->nombre->toBe('Viaje corto')->descripcion->toBe('Para la ruta');
});

test('agregar suma al final, y el mismo tema puede estar dos veces', function () {
    $playlist = playlistConTemas();

    $this->actingAs($this->duenio)
        ->post(route('playlists.agregar', $playlist), ['pistas' => [$this->pistas[0]->id]])
        ->assertRedirect();

    expect(titulosDe($playlist))->toBe(['Uno', 'Dos', 'Tres', 'Uno']);
});

test('quitar saca ese ítem y no el otro igual', function () {
    $playlist = playlistConTemas();
    $playlist->agregar([$this->pistas[0]->id]);
    $primerUno = $playlist->items()->first();

    $this->actingAs($this->duenio)->delete(route('playlists.quitar', [$playlist, $primerUno]))->assertRedirect();

    expect(titulosDe($playlist))->toBe(['Dos', 'Tres', 'Uno']);
});

test('un ítem de otra playlist no se puede quitar por esta', function () {
    $playlist = playlistConTemas();
    $ajeno = Playlist::factory()->for($this->duenio)->create();
    $ajeno->agregar([$this->pistas[0]->id]);

    $this->actingAs($this->duenio)
        ->delete(route('playlists.quitar', [$playlist, $ajeno->items()->first()]))
        ->assertNotFound();
});

test('reordenar guarda el orden nuevo', function () {
    $playlist = playlistConTemas();
    [$uno, $dos, $tres] = $playlist->items()->pluck('id')->all();

    $this->actingAs($this->duenio)
        ->put(route('playlists.ordenar', $playlist), ['items' => [$tres, $uno, $dos]])
        ->assertRedirect();

    expect(titulosDe($playlist))->toBe(['Tres', 'Uno', 'Dos']);
});

test('reordenar con ítems que faltan o sobran se rechaza', function () {
    $playlist = playlistConTemas();
    [$uno, $dos] = $playlist->items()->pluck('id')->all();
    $ajeno = Playlist::factory()->create();
    $ajeno->agregar([$this->pistas[0]->id]);

    $this->actingAs($this->duenio)
        ->put(route('playlists.ordenar', $playlist), ['items' => [$dos, $uno]])
        ->assertSessionHasErrors('items');
    $this->actingAs($this->duenio)
        ->put(route('playlists.ordenar', $playlist), ['items' => [$dos, $uno, $ajeno->items()->value('id')]])
        ->assertSessionHasErrors('items');

    expect(titulosDe($playlist))->toBe(['Uno', 'Dos', 'Tres']);
});

test('borrar la playlist se lleva sus ítems y los desmarcados', function () {
    $playlist = playlistConTemas();
    $this->actingAs($this->otro)->putJson(route('playlists.marcarTodos', $playlist), ['marcada' => false])->assertOk();

    $this->actingAs($this->duenio)->delete(route('playlists.destroy', $playlist))->assertRedirect(route('inicio'));

    expect(PlaylistItem::count())->toBe(0)
        ->and($this->otro->desmarcados()->count())->toBe(0);
});

test('si se borra una pista del catálogo, sale de las playlists', function () {
    $playlist = playlistConTemas();

    $this->pistas[1]->delete();

    expect(titulosDe($playlist))->toBe(['Uno', 'Tres']);
});

/* ---------- El checkbox: de cada oyente ---------- */

test('lo que desmarca uno no le cambia nada a otro', function () {
    $playlist = playlistConTemas();
    $dos = $playlist->items()->skip(1)->first();

    // Cualquiera marca y desmarca, aunque la playlist no sea suya.
    $this->actingAs($this->otro)
        ->putJson(route('playlists.marcar', [$playlist, $dos]), ['marcada' => false])
        ->assertOk()
        ->assertJson(['marcada' => false]);

    $this->actingAs($this->otro)->get(route('playlists.show', $playlist))
        ->assertInertia(fn ($p) => $p->where('items.1.marcada', false)->where('items.0.marcada', true));

    $this->actingAs($this->duenio)->get(route('playlists.show', $playlist))
        ->assertInertia(fn ($p) => $p->where('items.1.marcada', true));

    // Volver a marcarlo, y marcar dos veces seguidas, no rompe nada.
    $this->actingAs($this->otro)->putJson(route('playlists.marcar', [$playlist, $dos]), ['marcada' => true])->assertOk();
    $this->actingAs($this->otro)->putJson(route('playlists.marcar', [$playlist, $dos]), ['marcada' => true])->assertOk();
    expect($this->otro->desmarcados()->count())->toBe(0);
});

test('el checkbox del encabezado desmarca y marca todos', function () {
    $playlist = playlistConTemas();

    $this->actingAs($this->otro)->putJson(route('playlists.marcarTodos', $playlist), ['marcada' => false])->assertOk();
    expect($this->otro->desmarcados()->count())->toBe(3);

    // Desmarcar todos otra vez no duplica.
    $this->actingAs($this->otro)->putJson(route('playlists.marcarTodos', $playlist), ['marcada' => false])->assertOk();
    expect($this->otro->desmarcados()->count())->toBe(3);

    $this->actingAs($this->otro)->putJson(route('playlists.marcarTodos', $playlist), ['marcada' => true])->assertOk();
    expect($this->otro->desmarcados()->count())->toBe(0);
});

/* ---------- Pausas ---------- */

/** Lo que hay en la playlist, en orden: el título del tema o «pausa N». */
function ordenDe(Playlist $playlist): array
{
    return $playlist->items()->with('pista')->get()
        ->map(fn (PlaylistItem $i) => $i->esPausa() ? "pausa {$i->pausa_seg}" : $i->pista->titulo)
        ->all();
}

test('una pausa se agrega al final o después del ítem que se elija', function () {
    $playlist = playlistConTemas();
    $primero = $playlist->items()->first();

    $this->actingAs($this->duenio)
        ->post(route('playlists.agregarPausa', $playlist), ['segundos' => 30])
        ->assertRedirect();
    $this->actingAs($this->duenio)
        ->post(route('playlists.agregarPausa', $playlist), ['segundos' => 5, 'despues_de' => $primero->id])
        ->assertRedirect();

    expect(ordenDe($playlist))->toBe(['Uno', 'pausa 5', 'Dos', 'Tres', 'pausa 30'])
        ->and($playlist->items()->pluck('posicion')->all())->toBe([1, 2, 3, 4, 5]);
});

test('la pausa dura entre 1 segundo y una hora', function () {
    $playlist = playlistConTemas();

    foreach ([0, 3601, 'mucho', null] as $mal) {
        $this->actingAs($this->duenio)
            ->post(route('playlists.agregarPausa', $playlist), ['segundos' => $mal])
            ->assertSessionHasErrors('segundos');
    }

    $this->actingAs($this->duenio)->post(route('playlists.agregarPausa', $playlist), ['segundos' => 3600]);

    expect(ordenDe($playlist))->toContain('pausa 3600');
});

test('después de un ítem de otra playlist no se puede', function () {
    $playlist = playlistConTemas();
    $otra = Playlist::factory()->for($this->duenio)->create();
    $otra->agregar([$this->pistas[0]->id]);

    $this->actingAs($this->duenio)
        ->post(route('playlists.agregarPausa', $playlist), ['segundos' => 10, 'despues_de' => $otra->items()->first()->id])
        ->assertNotFound();
});

test('quien no la edita no le agrega ni le cambia pausas', function () {
    $playlist = playlistConTemas();
    $pausa = $playlist->agregarPausa(10);

    $this->actingAs($this->otro)->post(route('playlists.agregarPausa', $playlist), ['segundos' => 10])->assertForbidden();
    $this->actingAs($this->otro)->patch(route('playlists.cambiarPausa', [$playlist, $pausa]), ['segundos' => 20])->assertForbidden();

    expect($pausa->fresh()->pausa_seg)->toBe(10);
});

test('se le cambia la duración a una pausa, no a un tema ni a una de otra playlist', function () {
    $playlist = playlistConTemas();
    $pausa = $playlist->agregarPausa(10);
    $tema = $playlist->items()->whereNotNull('pista_id')->first();
    $otra = Playlist::factory()->for($this->duenio)->create();
    $ajena = $otra->agregarPausa(15);

    $this->actingAs($this->duenio)->patch(route('playlists.cambiarPausa', [$playlist, $pausa]), ['segundos' => 45])->assertRedirect();
    $this->actingAs($this->duenio)->patch(route('playlists.cambiarPausa', [$playlist, $tema]), ['segundos' => 45])->assertNotFound();
    $this->actingAs($this->duenio)->patch(route('playlists.cambiarPausa', [$playlist, $ajena]), ['segundos' => 45])->assertNotFound();

    expect($pausa->fresh()->pausa_seg)->toBe(45)
        ->and($ajena->fresh()->pausa_seg)->toBe(15);
});

test('la página manda las pausas, y la duración total las suma', function () {
    $this->pistas->each->update(['duracion_seg' => 100]);
    $playlist = playlistConTemas();
    $playlist->agregarPausa(30, $playlist->items()->first());

    $this->actingAs($this->otro)
        ->get(route('playlists.show', $playlist))
        ->assertInertia(fn ($p) => $p
            ->has('items', 4)
            ->where('items.0.tipo', 'tema')
            ->where('items.1.tipo', 'pausa')
            ->where('items.1.duracion', 30)
            ->where('items.1.marcada', true)
            ->missing('items.1.titulo')
            ->where('playlist.duracionTotal', 330)
            ->where('playlist.pausas', 1));
});

test('una pausa se desmarca, se reordena y se quita como un tema', function () {
    $playlist = playlistConTemas();
    $pausa = $playlist->agregarPausa(10);

    $this->actingAs($this->otro)
        ->putJson(route('playlists.marcar', [$playlist, $pausa]), ['marcada' => false])
        ->assertOk();
    expect($this->otro->desmarcados()->pluck('playlist_items.id')->all())->toBe([$pausa->id]);

    $ids = $playlist->items()->pluck('id')->all();
    $this->actingAs($this->duenio)
        ->put(route('playlists.ordenar', $playlist), ['items' => [$pausa->id, ...array_diff($ids, [$pausa->id])]])
        ->assertRedirect();
    expect(ordenDe($playlist))->toBe(['pausa 10', 'Uno', 'Dos', 'Tres']);

    $this->actingAs($this->duenio)->delete(route('playlists.quitar', [$playlist, $pausa]))->assertRedirect();
    expect(ordenDe($playlist))->toBe(['Uno', 'Dos', 'Tres']);
});

/* ---------- Arrastrar a una playlist: un álbum entero, y revisar antes ---------- */

test('agregar un álbum entero suma sus temas en el orden del disco', function () {
    $playlist = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Para el viaje']);
    $this->album->update(['titulo' => 'Cantos']);

    $this->actingAs($this->duenio)
        ->post(route('playlists.agregar', $playlist), ['album' => $this->album->id])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Se agregaron 3 temas de «Cantos» a «Para el viaje».');

    expect(titulosDe($playlist))->toBe(['Uno', 'Dos', 'Tres']);
});

test('agregar pide temas o un álbum que exista', function () {
    $playlist = playlistConTemas();

    $this->actingAs($this->duenio)->post(route('playlists.agregar', $playlist), [])->assertSessionHasErrors(['pistas', 'album']);
    $this->actingAs($this->duenio)->post(route('playlists.agregar', $playlist), ['album' => 9999])->assertSessionHasErrors('album');

    $vacio = Album::factory()->create();
    enLugar($vacio);
    $this->actingAs($this->duenio)->post(route('playlists.agregar', $playlist), ['album' => $vacio->id])->assertSessionHasErrors('album');

    expect($playlist->items()->count())->toBe(3);
});

test('revisar cuenta los temas y avisa cuáles ya están, sin agregar nada', function () {
    $playlist = Playlist::factory()->for($this->duenio)->create();
    $playlist->agregar([$this->pistas[2]->id]);
    $playlist->agregarPausa(10);

    $this->actingAs($this->duenio)
        ->postJson(route('playlists.revisar', $playlist), ['pistas' => [$this->pistas[0]->id, $this->pistas[2]->id]])
        ->assertOk()
        ->assertExactJson(['temas' => 2, 'yaEstan' => 1, 'repetidos' => ['Tres'], 'album' => null]);

    $this->actingAs($this->duenio)
        ->postJson(route('playlists.revisar', $playlist), ['album' => $this->album->id])
        ->assertOk()
        ->assertJsonPath('temas', 3)
        ->assertJsonPath('yaEstan', 1)
        ->assertJsonPath('album.titulo', $this->album->titulo);

    expect($playlist->items()->count())->toBe(2);
});

test('revisar nombra a lo sumo cinco repetidos', function () {
    $pistas = Pista::factory()->count(7)->for($this->album)->create();
    $playlist = Playlist::factory()->for($this->duenio)->create();
    $playlist->agregar($pistas->modelKeys());

    $this->actingAs($this->duenio)
        ->postJson(route('playlists.revisar', $playlist), ['pistas' => $pistas->modelKeys()])
        ->assertJsonPath('yaEstan', 7)
        ->assertJsonCount(5, 'repetidos');
});

test('quien no la edita no puede revisar ni agregar', function () {
    $playlist = playlistConTemas();

    $this->actingAs($this->otro)->postJson(route('playlists.revisar', $playlist), ['album' => $this->album->id])->assertForbidden();
    $this->actingAs($this->otro)->post(route('playlists.agregar', $playlist), ['album' => $this->album->id])->assertForbidden();
});

test('una pausa puede llevar una nota, que la página manda', function () {
    $playlist = playlistConTemas();

    $this->actingAs($this->duenio)
        ->post(route('playlists.agregarPausa', $playlist), ['segundos' => 20, 'nota' => '  Tiempo para acomodar el micrófono  '])
        ->assertRedirect();
    $this->actingAs($this->duenio)
        ->post(route('playlists.agregarPausa', $playlist), ['segundos' => 5, 'nota' => '   '])
        ->assertRedirect();

    $notas = $playlist->items()->whereNull('pista_id')->orderBy('posicion')->pluck('pausa_nota')->all();
    expect($notas)->toBe(['Tiempo para acomodar el micrófono', null]);

    $this->actingAs($this->otro)
        ->get(route('playlists.show', $playlist))
        ->assertInertia(fn ($p) => $p
            ->where('items.3.nota', 'Tiempo para acomodar el micrófono')
            ->where('items.4.nota', null)
            ->where('items.0.tipo', 'tema'));
});

test('la nota de una pausa es corta: hasta 120 caracteres', function () {
    $playlist = playlistConTemas();
    $pausa = $playlist->agregarPausa(10);

    $this->actingAs($this->duenio)
        ->post(route('playlists.agregarPausa', $playlist), ['segundos' => 10, 'nota' => str_repeat('a', 121)])
        ->assertSessionHasErrors('nota');
    $this->actingAs($this->duenio)
        ->patch(route('playlists.cambiarPausa', [$playlist, $pausa]), ['segundos' => 10, 'nota' => str_repeat('a', 121)])
        ->assertSessionHasErrors('nota');

    $this->actingAs($this->duenio)
        ->post(route('playlists.agregarPausa', $playlist), ['segundos' => 10, 'nota' => str_repeat('a', 120)])
        ->assertSessionHasNoErrors();
});

test('a una pausa se le cambia la nota, y se le borra', function () {
    $playlist = playlistConTemas();
    $pausa = $playlist->agregarPausa(10, null, 'Afinar');

    $this->actingAs($this->duenio)
        ->patch(route('playlists.cambiarPausa', [$playlist, $pausa]), ['segundos' => 10, 'nota' => 'Cambio de guitarra'])
        ->assertRedirect();
    expect($pausa->fresh()->pausa_nota)->toBe('Cambio de guitarra');

    $this->actingAs($this->duenio)
        ->patch(route('playlists.cambiarPausa', [$playlist, $pausa]), ['segundos' => 15, 'nota' => ''])
        ->assertRedirect();
    expect($pausa->fresh())->pausa_nota->toBeNull()->pausa_seg->toBe(15);
});

/* ---------- Duplicar ---------- */

test('duplicar copia los temas, las pausas y las partes, y se llama «… copia»', function () {
    $playlist = playlistConTemas();
    $playlist->update(['descripcion' => 'Para el auto']);
    $items = $playlist->items()->get();
    $playlist->agregarPausa(20, $items[0], 'Respirar');
    $playlist->dividir($items[1]->fresh(), 30);

    $this->actingAs($this->duenio)
        ->post(route('playlists.duplicar', $playlist))
        ->assertRedirect(route('playlists.show', $copia = Playlist::query()->latest('id')->first()))
        ->assertSessionHas('inertia.flash_data.toast.message', fn ($m) => str_starts_with($m, 'Se creó «Para el viaje copia».'));

    $deLaOriginal = fn (Playlist $p) => $p->items()->get()
        ->map(fn ($i) => $i->only(['pista_id', 'desde_seg', 'hasta_seg', 'pausa_seg', 'pausa_nota', 'posicion']))
        ->all();

    expect($copia->nombre)->toBe('Para el viaje copia')
        ->and($copia->descripcion)->toBe('Para el auto')
        ->and($copia->user_id)->toBe($this->duenio->id)
        ->and($copia->lugares()->exists())->toBeFalse()
        ->and($deLaOriginal($copia))->toBe($deLaOriginal($playlist))
        ->and($playlist->items()->count())->toBe(5);
});

test('duplicar otra vez la llama «copia 2»', function () {
    $playlist = playlistConTemas();

    $this->actingAs($this->duenio)->post(route('playlists.duplicar', $playlist));
    $this->actingAs($this->duenio)->post(route('playlists.duplicar', $playlist));

    expect(Playlist::query()->where('user_id', $this->duenio->id)->pluck('nombre')->all())
        ->toBe(['Para el viaje', 'Para el viaje copia', 'Para el viaje copia 2']);
});

test('quien la ve la duplica y la copia es suya, con lo que tenía desmarcado', function () {
    $playlist = playlistConTemas();
    $segundo = $playlist->items()->get()[1];
    $this->otro->desmarcados()->attach($segundo->id);

    $this->actingAs($this->otro)->post(route('playlists.duplicar', $playlist))->assertRedirect();

    $copia = Playlist::query()->where('user_id', $this->otro->id)->sole();
    $desmarcados = $this->otro->desmarcados()->pluck('playlist_items.id')->all();

    expect($copia->nombre)->toBe('Para el viaje copia')
        ->and($desmarcados)->toHaveCount(2)
        ->and($desmarcados)->toContain($copia->items()->get()[1]->id)
        ->and(titulosDe($copia))->toBe(['Uno', 'Dos', 'Tres']);
});

test('no se duplica lo que no se ve', function () {
    $privada = Playlist::factory()->for($this->duenio)->create();

    $this->actingAs($this->otro)->post(route('playlists.duplicar', $privada))->assertNotFound();

    expect(Playlist::count())->toBe(1);
});

test('la copia queda en la carpeta sólo si la puede editar', function () {
    $carpeta = Carpeta::factory()->for($this->duenio)->create();
    enLugar($carpeta);
    $playlist = playlistConTemas();
    $playlist->update(['carpeta_id' => $carpeta->id]);

    $this->actingAs($this->duenio)->post(route('playlists.duplicar', $playlist));
    $this->actingAs($this->otro)->post(route('playlists.duplicar', $playlist));

    expect(Playlist::query()->where('user_id', $this->duenio->id)->latest('id')->first()->carpeta_id)->toBe($carpeta->id)
        ->and(Playlist::query()->where('user_id', $this->otro->id)->sole()->carpeta_id)->toBeNull();
});

/* ---------- Copiar filas de una playlist a otra ---------- */

/** Las filas de una playlist como quedan en la base, sin ids. */
function filasDe(Playlist $p): array
{
    return $p->items()->get()
        ->map(fn ($i) => $i->only(['pista_id', 'desde_seg', 'hasta_seg', 'pausa_seg', 'pausa_nota']))
        ->all();
}

test('copia temas, pausas y partes a otra playlist, tal cual y al final', function () {
    $origen = playlistConTemas();
    [$uno, $dos] = $origen->items()->get();
    $pausa = $origen->agregarPausa(20, $uno, 'Respirar');
    $parte = $origen->dividir($dos->fresh(), 30);

    $destino = Playlist::factory()->for($this->otro)->create(['nombre' => 'Mía']);
    $destino->agregar([$this->pistas[2]->id]);

    $this->actingAs($this->otro)
        ->post(route('playlists.agregar', $destino), ['items' => [$parte->id, $pausa->id, $uno->id]])
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.message', 'Se agregaron 2 temas y una pausa a «Mía».');

    expect(filasDe($destino))->toBe([
        ['pista_id' => $this->pistas[2]->id, 'desde_seg' => null, 'hasta_seg' => null, 'pausa_seg' => null, 'pausa_nota' => null],
        ['pista_id' => $this->pistas[1]->id, 'desde_seg' => 30, 'hasta_seg' => null, 'pausa_seg' => null, 'pausa_nota' => null],
        ['pista_id' => null, 'desde_seg' => null, 'hasta_seg' => null, 'pausa_seg' => 20, 'pausa_nota' => 'Respirar'],
        ['pista_id' => $this->pistas[0]->id, 'desde_seg' => null, 'hasta_seg' => null, 'pausa_seg' => null, 'pausa_nota' => null],
    ])->and($origen->items()->count())->toBe(5);
});

test('revisar cuenta sólo los temas de las filas y avisa los repetidos', function () {
    $origen = playlistConTemas();
    [$uno] = $origen->items()->get();
    $pausa = $origen->agregarPausa(10, $uno);
    $destino = Playlist::factory()->for($this->otro)->create();
    $destino->agregar([$this->pistas[0]->id]);

    $this->actingAs($this->otro)
        ->postJson(route('playlists.revisar', $destino), ['items' => [$uno->id, $pausa->id]])
        ->assertOk()
        ->assertJson(['temas' => 1, 'yaEstan' => 1]);
});

test('no se copian filas de una playlist que no se ve', function () {
    $privada = Playlist::factory()->for($this->duenio)->create();
    $privada->agregar([$this->pistas[0]->id]);
    $destino = Playlist::factory()->for($this->otro)->create();

    $this->actingAs($this->otro)
        ->post(route('playlists.agregar', $destino), ['items' => [$privada->items()->value('id')]])
        ->assertNotFound();

    expect($destino->items()->count())->toBe(0);
});

test('no se copian temas que no puede escuchar', function () {
    $origen = playlistConTemas();
    $ajeno = Pista::factory()->create();
    $origen->agregar([$ajeno->id]);
    $destino = Playlist::factory()->for($this->otro)->create();

    $this->actingAs($this->otro)
        ->post(route('playlists.agregar', $destino), ['items' => [$origen->items()->get()->last()->id]])
        ->assertSessionHasErrors('items');

    expect($destino->items()->count())->toBe(0);
});

test('«Nueva playlist…» con filas elegidas las copia', function () {
    $origen = playlistConTemas();
    [$uno] = $origen->items()->get();
    $pausa = $origen->agregarPausa(15, $uno);

    $this->actingAs($this->otro)
        ->from(route('playlists.show', $origen))
        ->post(route('playlists.store'), ['nombre' => 'Recorte', 'items' => [$uno->id, $pausa->id]])
        ->assertRedirect(route('playlists.show', $origen));

    $nueva = Playlist::query()->where('nombre', 'Recorte')->sole();
    expect($nueva->user_id)->toBe($this->otro->id)
        ->and(array_column(filasDe($nueva), 'pausa_seg'))->toBe([null, 15]);
});
