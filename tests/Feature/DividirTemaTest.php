<?php

use App\Models\Album;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Script;
use App\Models\User;
use App\Scripts\CopiarPlaylist;
use App\Scripts\ScriptEnTexto;

beforeEach(function () {
    $this->duenio = User::factory()->create();
    $this->otro = User::factory()->create();
    $this->album = Album::factory()->create();
    $this->meditacion = Pista::factory()->for($this->album)->create(['titulo' => 'Meditación guiada', 'duracion_seg' => 1500]);
    $this->cierre = Pista::factory()->for($this->album)->create(['titulo' => 'Cierre', 'duracion_seg' => 200]);

    enLugar($this->duenio, $this->otro, $this->album);

    $this->playlist = Playlist::factory()->for($this->duenio)->create();
    $this->playlist->agregar([$this->meditacion->id, $this->cierre->id]);
    enLugar($this->playlist);

    $this->tema = $this->playlist->items()->where('pista_id', $this->meditacion->id)->sole();
});

/** [pista_id, desde_seg, hasta_seg] de cada ítem, en orden. */
function tramosDe(Playlist $playlist): array
{
    return $playlist->items()->get()->map(fn (PlaylistItem $i) => [$i->pista_id, $i->desde_seg, $i->hasta_seg])->all();
}

function dividir(PlaylistItem $item, int $en)
{
    return test()->actingAs(test()->duenio)->post(route('playlists.dividir', [test()->playlist, $item]), ['en' => $en]);
}

/* ---------- Dividir ---------- */

test('dividir deja dos partes seguidas con el tramo de cada una', function () {
    dividir($this->tema, 750)->assertRedirect();

    $m = $this->meditacion->id;
    expect(tramosDe($this->playlist))->toBe([[$m, null, 750], [$m, 750, null], [$this->cierre->id, null, null]])
        ->and($this->playlist->items()->pluck('posicion')->all())->toBe([1, 2, 3]);
});

test('la página manda las partes numeradas, con su duración, y el total no cambia', function () {
    dividir($this->tema, 750);

    $this->actingAs($this->otro)->get(route('playlists.show', $this->playlist))
        ->assertInertia(fn ($p) => $p
            ->where('playlist.duracionTotal', 1700)
            ->where('items.0.parte', 1)->where('items.0.desde', null)->where('items.0.hasta', 750)
            ->where('items.0.duracion', 750)->where('items.0.duracionTema', 1500)->where('items.0.continua', true)
            ->where('items.1.parte', 2)->where('items.1.desde', 750)->where('items.1.duracion', 750)
            ->where('items.1.continua', false)
            ->where('items.2.parte', null));
});

test('una parte se vuelve a dividir: tres partes, numeradas por el archivo', function () {
    dividir($this->tema, 600);
    $segunda = $this->playlist->items()->where('desde_seg', 600)->sole();
    dividir($segunda, 1200)->assertRedirect();

    $m = $this->meditacion->id;
    expect(tramosDe($this->playlist))->toBe([[$m, null, 600], [$m, 600, 1200], [$m, 1200, null], [$this->cierre->id, null, null]]);

    $this->actingAs($this->duenio)->get(route('playlists.show', $this->playlist))
        ->assertInertia(fn ($p) => $p->where('items.0.parte', 1)->where('items.1.parte', 2)->where('items.2.parte', 3));
});

test('el corte tiene que caer adentro del tramo', function (int $en) {
    dividir($this->tema, $en)->assertSessionHasErrors('en');

    expect($this->playlist->items()->count())->toBe(2);
})->with([0, 1500, 2000]);

test('no se divide una pausa', function () {
    $pausa = $this->playlist->agregarPausa(10);

    dividir($pausa, 5)->assertNotFound();
});

test('quien no edita la playlist no la divide', function () {
    $this->actingAs($this->otro)->post(route('playlists.dividir', [$this->playlist, $this->tema]), ['en' => 750])->assertForbidden();
    $this->actingAs($this->otro)->patch(route('playlists.cambiarTramo', [$this->playlist, $this->tema]), ['desde' => 10, 'hasta' => 20])->assertForbidden();
    $this->actingAs($this->otro)->post(route('playlists.unir', [$this->playlist, $this->tema]))->assertForbidden();

    expect($this->tema->fresh()->hasta_seg)->toBeNull();
});

test('un ítem de otra playlist da 404', function () {
    $otra = Playlist::factory()->for($this->duenio)->create();

    $this->actingAs($this->duenio)->post(route('playlists.dividir', [$otra, $this->tema]), ['en' => 750])->assertNotFound();
});

test('si alguien tenía desmarcado el tema, tiene desmarcadas las dos partes; los demás no', function () {
    $this->otro->desmarcados()->attach($this->tema->id, ['created_at' => now()]);

    dividir($this->tema, 750);
    $segunda = $this->playlist->items()->where('desde_seg', 750)->sole();

    expect($this->otro->desmarcados()->pluck('playlist_items.id')->all())->toEqualCanonicalizing([$this->tema->id, $segunda->id])
        ->and($this->duenio->desmarcados()->count())->toBe(0);
});

/* ---------- Ajustar y unir ---------- */

test('ajustar una parte guarda su tramo; el principio y el final quedan en null', function () {
    dividir($this->tema, 750);

    $this->actingAs($this->duenio)->patch(route('playlists.cambiarTramo', [$this->playlist, $this->tema]), ['desde' => 30, 'hasta' => 700])->assertRedirect();
    expect([$this->tema->fresh()->desde_seg, $this->tema->fresh()->hasta_seg])->toBe([30, 700]);

    $this->actingAs($this->duenio)->patch(route('playlists.cambiarTramo', [$this->playlist, $this->tema]), ['desde' => 0, 'hasta' => 1500]);
    expect([$this->tema->fresh()->desde_seg, $this->tema->fresh()->hasta_seg])->toBe([null, null]);
});

test('ajustar rechaza un tramo al revés o que se pasa del tema', function (int $desde, int $hasta, string $campo) {
    $this->actingAs($this->duenio)
        ->patch(route('playlists.cambiarTramo', [$this->playlist, $this->tema]), ['desde' => $desde, 'hasta' => $hasta])
        ->assertSessionHasErrors($campo);
})->with([
    'al revés' => [800, 700, 'desde'],
    'igual' => [700, 700, 'desde'],
    'se pasa' => [0, 1501, 'hasta'],
]);

test('unir dos partes deja el tema entero; sin continuación no hay nada que unir', function () {
    dividir($this->tema, 750);
    $this->playlist->agregarPausa(30, $this->tema);

    $this->actingAs($this->duenio)->post(route('playlists.unir', [$this->playlist, $this->tema]))->assertRedirect();

    // La pausa que había quedado en el medio no se toca.
    expect(tramosDe($this->playlist))->toBe([[$this->meditacion->id, null, null], [null, null, null], [$this->cierre->id, null, null]]);

    $this->actingAs($this->duenio)->post(route('playlists.unir', [$this->playlist, $this->tema]))->assertStatus(422);
});

test('unir la parte del medio de tres deja dos partes', function () {
    dividir($this->tema, 600);
    $segunda = $this->playlist->items()->where('desde_seg', 600)->sole();
    dividir($segunda, 1200);

    $this->actingAs($this->duenio)->post(route('playlists.unir', [$this->playlist, $segunda]))->assertRedirect();

    $m = $this->meditacion->id;
    expect(tramosDe($this->playlist))->toBe([[$m, null, 600], [$m, 600, null], [$this->cierre->id, null, null]]);
});

/* ---------- Al script ---------- */

test('al copiarla a un script, las partes conservan su tramo y su duración', function () {
    dividir($this->tema, 750);
    $script = Script::factory()->for($this->duenio)->create();

    app(CopiarPlaylist::class)($script, $this->playlist);
    $lineas = $script->bloques()->sole()->lineas()->get();

    expect($lineas->map(fn ($l) => [$l->desde_seg, $l->hasta_seg, $l->duracion_seg])->all())
        ->toBe([[null, 750, 750], [750, null, 750], [null, null, 200]])
        ->and($lineas[0]->tramo())->toBe('0:00–12:30')
        ->and($lineas[1]->tramo())->toBe('12:30–25:00')
        ->and($lineas[2]->tramo())->toBeNull()
        ->and(ScriptEnTexto::de($script))->toContain('Meditación guiada (12:30–25:00)');

    $this->actingAs($this->duenio)->get(route('scripts.show', $script))
        ->assertInertia(fn ($p) => $p
            ->where('bloques.0.lineas.1.tramo', '12:30–25:00')
            ->where('bloques.0.lineas.1.fila.desde', 750)
            ->where('bloques.0.lineas.1.fila.hasta', null)
            ->where('bloques.0.lineas.1.fila.duracion', 750)
            ->missing('bloques.0.lineas.2.fila.desde'));
});
