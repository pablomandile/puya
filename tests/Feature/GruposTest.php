<?php

use App\Http\Controllers\PlaylistController;
use App\Models\Album;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\PlaylistBloque;
use App\Models\PlaylistItem;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Grupos: una playlist marcada como grupo se inserta copiada en otras, adentro
 * de un bloque con su nombre que se mueve entero y se puede desagrupar.
 */

beforeEach(function () {
    $this->duenio = User::factory()->create();
    $this->otro = User::factory()->create();
    $this->album = Album::factory()->create();
    $this->pistas = Pista::factory()->count(4)->for($this->album)->sequence(
        ['titulo' => 'Uno', 'numero' => 1],
        ['titulo' => 'Dos', 'numero' => 2],
        ['titulo' => 'Tres', 'numero' => 3],
        ['titulo' => 'Cuatro', 'numero' => 4],
    )->create();

    enLugar($this->duenio, $this->otro, $this->album);

    $this->playlist = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Retiro']);
    $this->playlist->agregar([$this->pistas[0]->id]);
    enLugar($this->playlist);

    $this->grupo = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Apertura', 'es_grupo' => true]);
    $this->grupo->agregar([$this->pistas[1]->id, $this->pistas[2]->id]);
});

/**
 * La playlist como se ve: cada ítem con los nombres de sus bloques, de afuera
 * hacia adentro («Apertura › Dos»).
 *
 * @return list<string>
 */
function conBloques(Playlist $playlist): array
{
    $bloques = PlaylistBloque::query()->where('playlist_id', $playlist->id)->get()->keyBy('id');

    return array_values($playlist->items()->with('pista')->get()->map(function (PlaylistItem $i) use ($bloques) {
        $nombres = [];
        for ($b = $i->bloque_id; $b !== null; $b = $bloques[$b]->padre_id) {
            array_unshift($nombres, $bloques[$b]->nombre);
        }

        return implode(' › ', [...$nombres, $i->pista?->titulo ?? 'pausa']);
    })->all());
}

function insertar(Playlist $en, Playlist $grupo): void
{
    test()->actingAs(test()->duenio)
        ->post(route('playlists.insertarGrupo', $en), ['grupo' => $grupo->id])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
}

/* ---------- Crear ---------- */

test('se crea un grupo con las filas elegidas, y va marcado en la barra', function () {
    $items = $this->playlist->items()->pluck('id')->all();

    $this->actingAs($this->duenio)
        ->post(route('playlists.store'), ['nombre' => 'Cierre', 'grupo' => true, 'items' => $items])
        ->assertInertiaFlash('toast.message', 'Se creó «Cierre» con un tema. '.PlaylistController::AVISO_PRIVADA);

    $grupo = Playlist::query()->where('nombre', 'Cierre')->firstOrFail();
    expect($grupo->es_grupo)->toBeTrue()
        ->and(conBloques($grupo))->toBe(['Uno']);

    $this->actingAs($this->duenio)->get(route('playlists.show', $grupo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('playlist.esGrupo', true)
            ->where('playlists', fn ($ps) => collect($ps)->firstWhere('id', $grupo->id)['grupo'] === true
                && collect($ps)->firstWhere('id', $this->playlist->id)['grupo'] === false));
});

test('un grupo vacío se crea desde la barra', function () {
    $this->actingAs($this->duenio)
        ->post(route('playlists.store'), ['nombre' => 'Vacío', 'grupo' => true])
        ->assertInertiaFlash('toast.message', 'Se creó el grupo «Vacío». '.PlaylistController::AVISO_PRIVADA);
});

/* ---------- Insertar ---------- */

test('insertar un grupo copia sus temas al final, en un bloque con su nombre', function () {
    insertar($this->playlist, $this->grupo);

    expect(conBloques($this->playlist))->toBe(['Uno', 'Apertura › Dos', 'Apertura › Tres'])
        ->and($this->playlist->cambios()->latest('id')->value('descripcion'))->toBe('Insertó el grupo «Apertura»');

    // Es una copia: cambiar el grupo después no la toca.
    $this->grupo->agregar([$this->pistas[3]->id]);
    $this->grupo->update(['nombre' => 'Otro nombre']);

    expect(conBloques($this->playlist))->toBe(['Uno', 'Apertura › Dos', 'Apertura › Tres']);
});

test('la página manda los bloques y en cuál está cada ítem', function () {
    insertar($this->playlist, $this->grupo);
    $bloque = $this->playlist->bloques()->firstOrFail();

    $this->actingAs($this->otro)->get(route('playlists.show', $this->playlist))
        ->assertInertia(fn (Assert $page) => $page
            ->where('bloques', [['id' => $bloque->id, 'padre' => null, 'nombre' => 'Apertura']])
            ->where('items.0.bloque', null)
            ->where('items.1.bloque', $bloque->id)
            ->where('items.2.bloque', $bloque->id));
});

test('los grupos se anidan: un grupo adentro de otro se copia con su bloque', function () {
    $grande = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Mañana', 'es_grupo' => true]);
    $grande->agregar([$this->pistas[3]->id]);
    insertar($grande, $this->grupo);

    expect(conBloques($grande))->toBe(['Cuatro', 'Apertura › Dos', 'Apertura › Tres']);

    insertar($this->playlist, $grande);

    expect(conBloques($this->playlist))->toBe([
        'Uno', 'Mañana › Cuatro', 'Mañana › Apertura › Dos', 'Mañana › Apertura › Tres',
    ]);
});

test('no se inserta un grupo vacío, uno que no se ve, uno en sí mismo, ni una playlist común', function () {
    $vacio = Playlist::factory()->for($this->duenio)->create(['es_grupo' => true]);
    $ajeno = Playlist::factory()->create(['es_grupo' => true]);
    $ajeno->agregar([$this->pistas[0]->id]);

    foreach ([[$this->playlist, $vacio], [$this->playlist, $ajeno], [$this->grupo, $this->grupo], [$this->grupo, $this->playlist]] as [$en, $grupo]) {
        $this->actingAs($this->duenio)
            ->post(route('playlists.insertarGrupo', $en), ['grupo' => $grupo->id])
            ->assertSessionHasErrors('grupo');
    }

    expect(conBloques($this->playlist))->toBe(['Uno']);
});

test('insertar en una playlist ajena que no edita no se puede', function () {
    $this->actingAs($this->otro)
        ->post(route('playlists.insertarGrupo', $this->playlist), ['grupo' => $this->grupo->id])
        ->assertForbidden();
});

/* ---------- Desagrupar y quitar ---------- */

test('desagrupar deja lo que tenía en su lugar, y se deshace', function () {
    insertar($this->playlist, $this->grupo);
    $bloque = $this->playlist->bloques()->firstOrFail();

    $this->actingAs($this->duenio)
        ->post(route('playlists.desagrupar', [$this->playlist, $bloque]))
        ->assertRedirect();

    expect(conBloques($this->playlist))->toBe(['Uno', 'Dos', 'Tres'])
        ->and($this->playlist->bloques()->count())->toBe(0);

    $cambio = $this->playlist->cambios()->latest('id')->firstOrFail();
    expect($cambio->descripcion)->toBe('Desagrupó «Apertura»');

    $this->actingAs($this->duenio)->post(route('playlists.deshacer', $this->playlist), ['cambio' => $cambio->id]);

    expect(conBloques($this->playlist))->toBe(['Uno', 'Apertura › Dos', 'Apertura › Tres']);
});

test('desagrupar el de afuera deja el de adentro', function () {
    $grande = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Mañana', 'es_grupo' => true]);
    insertar($grande, $this->grupo);
    insertar($this->playlist, $grande);

    $afuera = $this->playlist->bloques()->where('nombre', 'Mañana')->firstOrFail();
    $this->actingAs($this->duenio)->post(route('playlists.desagrupar', [$this->playlist, $afuera]));

    expect(conBloques($this->playlist))->toBe(['Uno', 'Apertura › Dos', 'Apertura › Tres']);
});

test('quitar un bloque se lleva todo lo de adentro, y deshacer lo trae con sus bloques', function () {
    $grande = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Mañana', 'es_grupo' => true]);
    insertar($grande, $this->grupo);
    insertar($this->playlist, $grande);
    $antes = conBloques($this->playlist);

    $afuera = $this->playlist->bloques()->where('nombre', 'Mañana')->firstOrFail();
    $this->actingAs($this->duenio)->delete(route('playlists.quitarBloque', [$this->playlist, $afuera]))->assertRedirect();

    expect(conBloques($this->playlist))->toBe(['Uno'])
        ->and($this->playlist->bloques()->count())->toBe(0);

    $cambio = $this->playlist->cambios()->latest('id')->firstOrFail();
    $this->actingAs($this->duenio)->post(route('playlists.deshacer', $this->playlist), ['cambio' => $cambio->id]);
    expect(conBloques($this->playlist))->toBe($antes);

    $this->actingAs($this->duenio)->post(route('playlists.rehacer', $this->playlist), ['cambio' => $cambio->id]);
    expect(conBloques($this->playlist))->toBe(['Uno']);
});

test('un bloque de otra playlist no se toca desde ésta', function () {
    insertar($this->playlist, $this->grupo);
    $bloque = $this->playlist->bloques()->firstOrFail();
    $otra = Playlist::factory()->for($this->duenio)->create();

    $this->actingAs($this->duenio)->post(route('playlists.desagrupar', [$otra, $bloque]))->assertNotFound();
});

test('quitar lo último de un bloque se lleva el bloque', function () {
    insertar($this->playlist, $this->grupo);

    foreach ($this->playlist->items()->whereNotNull('bloque_id')->get() as $item) {
        $this->actingAs($this->duenio)->delete(route('playlists.quitar', [$this->playlist, $item]));
    }

    expect($this->playlist->bloques()->count())->toBe(0);
});

/* ---------- Ordenar ---------- */

test('el bloque se mueve entero y un ítem entra o sale según dónde cae', function () {
    insertar($this->playlist, $this->grupo);
    $b = $this->playlist->bloques()->value('id');
    [$uno, $dos, $tres] = $this->playlist->items()->pluck('id')->all();

    // El bloque arriba y «Uno» adentro, al final.
    $this->actingAs($this->duenio)->put(route('playlists.ordenar', $this->playlist), ['orden' => [
        ['tipo' => 'bloque', 'id' => $b, 'en' => null],
        ['tipo' => 'item', 'id' => $dos, 'en' => $b],
        ['tipo' => 'item', 'id' => $tres, 'en' => $b],
        ['tipo' => 'item', 'id' => $uno, 'en' => $b],
    ]])->assertSessionHasNoErrors();

    expect(conBloques($this->playlist))->toBe(['Apertura › Dos', 'Apertura › Tres', 'Apertura › Uno']);

    // «Dos», afuera.
    $this->actingAs($this->duenio)->put(route('playlists.ordenar', $this->playlist), ['orden' => [
        ['tipo' => 'item', 'id' => $dos, 'en' => null],
        ['tipo' => 'bloque', 'id' => $b, 'en' => null],
        ['tipo' => 'item', 'id' => $tres, 'en' => $b],
        ['tipo' => 'item', 'id' => $uno, 'en' => $b],
    ]])->assertSessionHasNoErrors();

    expect(conBloques($this->playlist))->toBe(['Dos', 'Apertura › Tres', 'Apertura › Uno']);
});

test('un orden que parte un bloque, o sin todos los bloques, se rechaza', function () {
    insertar($this->playlist, $this->grupo);
    $b = $this->playlist->bloques()->value('id');
    [$uno, $dos, $tres] = $this->playlist->items()->pluck('id')->all();

    $partido = [
        ['tipo' => 'bloque', 'id' => $b, 'en' => null],
        ['tipo' => 'item', 'id' => $dos, 'en' => $b],
        ['tipo' => 'item', 'id' => $uno, 'en' => null],
        ['tipo' => 'item', 'id' => $tres, 'en' => $b],
    ];
    $sinBloque = [
        ['tipo' => 'item', 'id' => $uno, 'en' => null],
        ['tipo' => 'item', 'id' => $dos, 'en' => null],
        ['tipo' => 'item', 'id' => $tres, 'en' => null],
    ];
    $antesDelBloque = [
        ['tipo' => 'item', 'id' => $dos, 'en' => $b],
        ['tipo' => 'bloque', 'id' => $b, 'en' => null],
        ['tipo' => 'item', 'id' => $tres, 'en' => $b],
        ['tipo' => 'item', 'id' => $uno, 'en' => null],
    ];

    foreach ([$partido, $sinBloque, $antesDelBloque] as $orden) {
        $this->actingAs($this->duenio)
            ->put(route('playlists.ordenar', $this->playlist), ['orden' => $orden])
            ->assertSessionHasErrors('orden');
    }

    expect(conBloques($this->playlist))->toBe(['Uno', 'Apertura › Dos', 'Apertura › Tres']);
});

/* ---------- Lo demás respeta los bloques ---------- */

test('una pausa o un corte adentro de un bloque quedan en el bloque', function () {
    insertar($this->playlist, $this->grupo);
    $dos = $this->playlist->items()->whereNotNull('bloque_id')->firstOrFail();

    $this->actingAs($this->duenio)
        ->post(route('playlists.agregarPausa', $this->playlist), ['segundos' => 10, 'despues_de' => $dos->id]);
    $this->actingAs($this->duenio)
        ->post(route('playlists.dividir', [$this->playlist, $dos]), ['en' => 60]);

    expect(conBloques($this->playlist))->toBe([
        'Uno', 'Apertura › Dos', 'Apertura › Dos', 'Apertura › pausa', 'Apertura › Tres',
    ]);
});

test('duplicar copia los bloques; copiar filas a otra playlist las pasa sueltas', function () {
    insertar($this->playlist, $this->grupo);

    $this->actingAs($this->otro)->post(route('playlists.duplicar', $this->playlist));
    $copia = Playlist::query()->where('user_id', $this->otro->id)->firstOrFail();

    expect(conBloques($copia))->toBe(['Uno', 'Apertura › Dos', 'Apertura › Tres'])
        ->and($copia->bloques()->value('id'))->not->toBe($this->playlist->bloques()->value('id'));

    $destino = Playlist::factory()->for($this->duenio)->create();
    $this->actingAs($this->duenio)->post(route('playlists.agregar', $destino), [
        'items' => $this->playlist->items()->whereNotNull('bloque_id')->pluck('id')->all(),
    ]);

    expect(conBloques($destino))->toBe(['Dos', 'Tres']);
});

test('duplicar un grupo da otro grupo', function () {
    $this->actingAs($this->duenio)->post(route('playlists.duplicar', $this->grupo));

    expect(Playlist::query()->where('nombre', 'Apertura copia')->value('es_grupo'))->toBeTrue();
});

test('deshacer un cambio de antes de los grupos deja todo suelto', function () {
    // Una foto vieja, sin bloques ni bloque_id, como las que hay en producción.
    insertar($this->playlist, $this->grupo);
    $cambio = $this->playlist->cambios()->latest('id')->firstOrFail();
    $antes = $cambio->antes;
    unset($antes['bloques']);
    $antes['items'] = array_map(function ($i) {
        unset($i['bloque_id']);

        return $i;
    }, $antes['items']);
    $cambio->update(['antes' => $antes]);

    $this->actingAs($this->duenio)->post(route('playlists.deshacer', $this->playlist), ['cambio' => $cambio->id]);

    expect(conBloques($this->playlist))->toBe(['Uno'])
        ->and($this->playlist->bloques()->count())->toBe(0);
});

test('el checkbox de un bloque desmarca sólo lo del bloque, y sólo para quien lo toca', function () {
    insertar($this->playlist, $this->grupo);
    $delBloque = $this->playlist->items()->whereNotNull('bloque_id')->pluck('id')->all();

    $this->actingAs($this->otro)
        ->putJson(route('playlists.marcarTodos', $this->playlist), ['marcada' => false, 'items' => $delBloque])
        ->assertOk();

    expect($this->otro->desmarcados()->pluck('playlist_items.id')->sort()->values()->all())->toBe($delBloque)
        ->and($this->duenio->desmarcados()->count())->toBe(0);
});
