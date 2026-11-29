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

/**
 * @param  array<string, string>  $tags
 */
function subir(array $tags = [], bool $conPortada = false, ?string $lote = null, string $nombre = 'pista.mp3', int $frames = 200)
{
    return test()->actingAs(test()->admin)->post(route('admin.subir.store'), [
        'archivo' => Mp3DePrueba::crear($tags, $conPortada, $frames, $nombre),
        'lote' => $lote,
    ], ['Accept' => 'application/json']);
}

$cd = [
    'title' => 'Zamba de mi esperanza',
    'artist' => 'Ana Pérez',
    'album' => 'Canciones del monte',
    'year' => '2019',
    'genre' => 'Folklore',
    'track_number' => '3/12',
    'part_of_a_set' => '1/2',
    'composer' => 'Luis Morales',
];

test('un usuario común no puede subir (404)', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('admin.subir.store'), ['archivo' => Mp3DePrueba::crear()])
        ->assertNotFound();

    expect(Pista::count())->toBe(0);
});

test('la pantalla de subida es sólo para admins', function () {
    $this->actingAs($this->admin)->get(route('admin.subir'))->assertOk()
        ->assertInertia(fn ($p) => $p->component('admin/Subir'));

    $this->actingAs(User::factory()->create())->get(route('admin.subir'))->assertNotFound();
});

test('lee todos los tags del MP3 y arma el álbum', function () use ($cd) {
    subir($cd, conPortada: true)->assertCreated()->assertJsonPath('estado', 'agregada');

    $album = Album::sole();
    expect($album)
        ->titulo->toBe('Canciones del monte')
        ->interprete->toBe('Ana Pérez')
        ->anio->toBe(2019)
        ->genero->toBe('Folklore')
        ->revisar->toBeFalse()
        ->subido_por->toBe($this->admin->id);

    $pista = Pista::sole();
    expect($pista)
        ->titulo->toBe('Zamba de mi esperanza')
        ->interprete->toBe('Ana Pérez')
        ->compositor->toBe('Luis Morales')
        ->numero->toBe(3)
        ->disco->toBe(1)
        ->duracion_seg->toBe(5)
        ->bitrate->toBe(128);

    // Todos los tags crudos, para el panel «Información», y los datos técnicos.
    expect($pista->tags['id3v2']['title'])->toBe('Zamba de mi esperanza')
        ->and($pista->tags['id3v2']['composer'])->toBe('Luis Morales')
        ->and($pista->tags['audio']['sample_rate'])->toBe('44100 Hz')
        ->and($pista->tags['id3v2'])->not->toHaveKey('picture');

    Storage::disk('local')->assertExists($pista->archivo);
    expect($pista->archivo)->toStartWith("audio/{$album->id}/");
});

test('la carátula embebida queda como portada del álbum, en JPG', function () use ($cd) {
    subir($cd, conPortada: true);

    $album = Album::sole();
    expect($album->portada)->toBe("portadas/album-{$album->id}.jpg")
        ->and($album->portada_origen)->toBe(Album::PORTADA_EMBEBIDA);

    $jpg = Storage::disk('local')->get($album->portada);
    expect(getimagesizefromstring($jpg)['mime'])->toBe('image/jpeg');
});

test('las pistas del mismo CD van al mismo álbum aunque se suban de a una', function () use ($cd) {
    subir($cd);
    subir([...$cd, 'title' => 'Chacarera del rancho', 'track_number' => '4/12']);
    // El mismo álbum escrito con otras mayúsculas y espacios.
    subir([...$cd, 'title' => 'Vidala', 'album' => '  canciones   DEL monte ', 'track_number' => '5']);

    expect(Album::count())->toBe(1)
        ->and(Album::sole()->pistas()->pluck('titulo')->all())
        ->toBe(['Zamba de mi esperanza', 'Chacarera del rancho', 'Vidala']);
});

test('el mismo MP3 dos veces no se duplica', function () {
    $archivo = Mp3DePrueba::crear(['title' => 'Uno', 'album' => 'Disco', 'artist' => 'X']);

    $this->actingAs($this->admin)->post(route('admin.subir.store'), ['archivo' => $archivo], ['Accept' => 'application/json'])
        ->assertCreated();

    $copia = new UploadedFile($archivo->getRealPath(), 'copia.mp3', 'audio/mpeg', null, true);
    $this->actingAs($this->admin)->post(route('admin.subir.store'), ['archivo' => $copia], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('estado', 'repetida');

    expect(Pista::count())->toBe(1)
        ->and(Storage::disk('local')->allFiles('audio'))->toHaveCount(1);
});

test('un compilado sin «artista del álbum» queda en un solo álbum dentro de la misma tanda', function () {
    $lote = (string) Str::uuid();

    subir(['title' => 'Tema A', 'artist' => 'Ana', 'album' => 'Clásicos del sur'], lote: $lote);
    subir(['title' => 'Tema B', 'artist' => 'Beto', 'album' => 'Clásicos del sur'], lote: $lote);
    subir(['title' => 'Tema C', 'artist' => 'Carla', 'album' => 'Clásicos del sur'], lote: $lote);

    expect(Album::count())->toBe(1)
        ->and(Album::sole()->interprete)->toBe('Varios intérpretes')
        ->and(Pista::orderBy('id')->pluck('interprete')->all())->toBe(['Ana', 'Beto', 'Carla']);
});

test('con «artista del álbum» (TPE2) agrupa por ese y no por el de cada tema', function () {
    subir(['title' => 'Tema A', 'artist' => 'Ana', 'band' => 'Orquesta Típica', 'album' => 'En vivo']);
    subir(['title' => 'Tema B', 'artist' => 'Beto', 'band' => 'Orquesta Típica', 'album' => 'En vivo']);

    expect(Album::count())->toBe(1)
        ->and(Album::sole()->interprete)->toBe('Orquesta Típica');
});

test('sin tags, el título sale del nombre del archivo y el álbum queda para revisar', function () {
    $lote = (string) Str::uuid();

    subir(lote: $lote, nombre: '03 - Zamba de mi esperanza.mp3');
    // Otra duración: sin tags, dos silencios iguales serían el mismo archivo.
    subir(lote: $lote, nombre: '04_Chacarera.mp3', frames: 210);

    $album = Album::sole();
    expect($album->titulo)->toBe('Sin título')
        ->and($album->revisar)->toBeTrue()
        ->and(Pista::orderBy('id')->pluck('titulo')->all())->toBe(['Zamba de mi esperanza', 'Chacarera']);
});

test('un archivo que no es MP3 se rechaza y no deja nada en el disco', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.subir.store'), ['archivo' => Mp3DePrueba::falso()], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('archivo');

    expect(Album::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

test('sólo acepta la extensión mp3', function () {
    $wav = new UploadedFile(Mp3DePrueba::crear()->getRealPath(), 'tema.wav', 'audio/wav', null, true);

    $this->actingAs($this->admin)
        ->post(route('admin.subir.store'), ['archivo' => $wav], ['Accept' => 'application/json'])
        ->assertJsonValidationErrors('archivo');
});
