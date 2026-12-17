<?php

use App\Models\Album;
use App\Models\Pista;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Mp3DePrueba;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->admin()->create();
});

/** Un álbum con pistas de verdad en el disco, subidas por el camino normal. */
function cdSubido(int $pistas = 2, bool $conPortada = true): Album
{
    $lote = (string) Str::uuid();

    for ($i = 1; $i <= $pistas; $i++) {
        test()->actingAs(test()->admin)->post(route('admin.subir.store'), [
            'archivo' => Mp3DePrueba::crear(
                ['title' => "Tema {$i}", 'artist' => 'Ana', 'album' => 'El disco', 'track_number' => (string) $i],
                $conPortada,
                200 + $i,
            ),
            'lote' => $lote,
        ], ['Accept' => 'application/json'])->assertSuccessful();
    }

    return Album::sole();
}

test('la biblioteca lista los álbumes habilitados en sus lugares', function () {
    [$uno, $dos] = Album::factory()->count(2)->create();
    Album::factory()->create(); // en ningún lugar
    $usuario = User::factory()->create();
    enLugar($usuario, $uno, $dos);

    $this->actingAs($usuario)
        ->get(route('inicio'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('Biblioteca')->has('albums', 2));
});

test('un pendiente no ve los álbumes', function () {
    $album = Album::factory()->create();

    $this->actingAs(User::factory()->pendiente()->create())
        ->get(route('albums.show', $album))
        ->assertRedirect(route('espera'));
});

test('la página del álbum trae las pistas en orden, con sus tags', function () {
    $album = cdSubido(3);
    $usuario = User::factory()->create();
    enLugar($usuario, $album);

    $this->actingAs($usuario)
        ->get(route('albums.show', $album))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('albums/Show')
            ->where('album.titulo', 'El disco')
            ->where('pistas.0.titulo', 'Tema 1')
            ->where('pistas.2.titulo', 'Tema 3')
            ->where('pistas.0.tags.id3v2.album', 'El disco')
            ->has('pistas', 3));
});

test('la carátula se sirve sólo con sesión', function () {
    $album = cdSubido(1);
    $usuario = User::factory()->create();

    // Fuera de sus lugares, no existe.
    $this->actingAs($usuario)->get(route('albums.portada', $album))->assertNotFound();

    enLugar($usuario, $album);
    $this->actingAs($usuario)
        ->get(route('albums.portada', $album))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    auth()->logout();
    $this->get(route('albums.portada', $album))->assertRedirect(route('login'));
});

test('un álbum sin carátula da 404 en la portada', function () {
    $this->actingAs($this->admin)
        ->get(route('albums.portada', Album::factory()->create()))
        ->assertNotFound();
});

test('el admin corrige los datos del álbum y deja de estar para revisar', function () {
    $album = Album::factory()->create(['revisar' => true]);

    $this->actingAs($this->admin)
        ->patch(route('albums.update', $album), [
            'titulo' => 'Título bueno',
            'interprete' => 'Intérprete bueno',
            'anio' => 1998,
            'genero' => 'Tango',
        ])
        ->assertRedirect();

    expect($album->fresh())
        ->titulo->toBe('Título bueno')
        ->anio->toBe(1998)
        ->revisar->toBeFalse()
        ->clave->toBe(Album::claveDe('Título bueno', 'Intérprete bueno'));
});

test('no se puede renombrar un álbum igual a otro', function () {
    Album::factory()->create(['titulo' => 'Uno', 'interprete' => 'Ana', 'clave' => Album::claveDe('Uno', 'Ana')]);
    $otro = Album::factory()->create();

    $this->actingAs($this->admin)
        ->patch(route('albums.update', $otro), ['titulo' => 'UNO', 'interprete' => 'ana'])
        ->assertSessionHasErrors('titulo');
});

test('un usuario común no puede editar, borrar ni cambiar carátulas (404)', function () {
    $album = Album::factory()->create();
    $pista = Pista::factory()->for($album)->create();
    $this->actingAs(User::factory()->create());

    $this->patch(route('albums.update', $album), ['titulo' => 'X'])->assertNotFound();
    $this->delete(route('albums.destroy', $album))->assertNotFound();
    $this->post(route('albums.portada.update', $album), ['imagen' => UploadedFile::fake()->image('t.jpg')])->assertNotFound();
    $this->patch(route('pistas.update', $pista), ['titulo' => 'X'])->assertNotFound();
    $this->delete(route('pistas.destroy', $pista))->assertNotFound();

    expect(Album::count())->toBe(1)->and(Pista::count())->toBe(1);
});

test('una carátula subida a mano no la pisa ninguna subida posterior', function () {
    $album = cdSubido(1, conPortada: false);

    $this->actingAs($this->admin)
        ->post(route('albums.portada.update', $album), ['imagen' => UploadedFile::fake()->image('tapa.png', 600, 600)])
        ->assertRedirect();

    $album->refresh();
    expect($album->portada_origen)->toBe(Album::PORTADA_MANUAL);
    $antes = Storage::disk('local')->get($album->portada);

    // Llega otra pista del mismo CD, esta con carátula embebida.
    $this->actingAs($this->admin)->post(route('admin.subir.store'), [
        'archivo' => Mp3DePrueba::crear(['title' => 'Otro', 'artist' => 'Ana', 'album' => 'El disco'], true, 230),
    ], ['Accept' => 'application/json'])->assertCreated();

    expect(Storage::disk('local')->get($album->fresh()->portada))->toBe($antes);
});

test('corregir una pista guarda en la base y deja el MP3 como estaba', function () {
    $album = cdSubido(1);
    $pista = $album->pistas()->first();
    $antes = Storage::disk('local')->get($pista->archivo);

    $this->actingAs($this->admin)
        ->patch(route('pistas.update', $pista), [
            'titulo' => 'Título corregido',
            'interprete' => 'Otra',
            'numero' => 7,
            'disco' => 2,
        ])
        ->assertRedirect();

    $pista->refresh();
    expect($pista->titulo)->toBe('Título corregido')
        ->and($pista->numero)->toBe(7)
        ->and($pista->tags_editados_en)->not->toBeNull()
        // Los tags originales siguen ahí para el panel «Información».
        ->and($pista->tags['id3v2']['title'])->toBe('Tema 1')
        ->and(Storage::disk('local')->get($pista->archivo))->toBe($antes);
});

test('borrar una pista borra su archivo', function () {
    $album = cdSubido(2);
    $pista = $album->pistas()->first();

    $this->actingAs($this->admin)->delete(route('pistas.destroy', $pista))->assertRedirect();

    Storage::disk('local')->assertMissing($pista->archivo);
    expect($album->pistas()->count())->toBe(1);
});

test('borrar la última pista borra también el álbum', function () {
    $album = cdSubido(1);

    $this->actingAs($this->admin)
        ->delete(route('pistas.destroy', $album->pistas()->first()))
        ->assertRedirect(route('inicio'));

    expect(Album::count())->toBe(0);
});

test('borrar un álbum borra sus pistas, sus archivos y su carátula', function () {
    $album = cdSubido(2);
    $portada = $album->portada;

    $this->actingAs($this->admin)
        ->delete(route('albums.destroy', $album))
        ->assertRedirect(route('inicio'));

    expect(Album::count())->toBe(0)
        ->and(Pista::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles("audio/{$album->id}"))->toBe([]);
    Storage::disk('local')->assertMissing($portada);
});
