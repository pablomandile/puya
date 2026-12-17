<?php

use App\Models\Album;
use App\Models\Fuente;
use App\Models\Pista;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Mp3DePrueba;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->admin()->create();
    $this->usuario = User::factory()->create();
    // La «nube» local se crea sólo si el test la usa (ver pistaEnLaNube()).
    $this->nube = null;
});

afterEach(function () {
    if ($this->nube !== null) {
        File::deleteDirectory($this->nube);
    }
});

/** Una pista subida a mano (está en el servidor). */
function pistaSubida(string $titulo = 'Zamba', int $numero = 1, int $frames = 400): Pista
{
    test()->actingAs(test()->admin)->post(route('admin.subir.store'), [
        'archivo' => Mp3DePrueba::crear(['title' => $titulo, 'artist' => 'Ana', 'album' => 'El disco', 'track_number' => (string) $numero], frames: $frames),
    ], ['Accept' => 'application/json'])->assertSuccessful();

    $pista = Pista::query()->where('titulo', $titulo)->sole();
    // Habilitada en el lugar del oyente: lo que se prueba acá es el audio.
    enLugar(test()->usuario, $pista->album);

    return $pista;
}

/** Una pista importada de una «nube» local, que todavía no se trajo. */
function pistaEnLaNube(string $nombre = '01 - Vidala.mp3', int $frames = 300): Pista
{
    test()->nube ??= sys_get_temp_dir().'/puya-nube-'.uniqid();
    File::ensureDirectoryExists(test()->nube.'/CD');
    copy(Mp3DePrueba::crear(['title' => 'Vidala', 'album' => 'De la nube'], frames: $frames)->getRealPath(), test()->nube.'/CD/'.$nombre);

    $fuente = Fuente::firstOrCreate(['nombre' => 'Nube'], ['tipo' => Fuente::TIPO_LOCAL, 'ruta' => test()->nube]);
    test()->actingAs(test()->admin)->postJson(route('admin.nube.importar', $fuente), ['carpeta' => 'CD'])->assertOk();

    $pista = Pista::query()->where('nombre_original', $nombre)->sole();
    enLugar(test()->usuario, $pista->album);

    return $pista;
}

test('el audio entero sale con 200 y anuncia que acepta rangos', function () {
    $pista = pistaSubida();
    $bytes = Storage::disk('local')->get($pista->archivo);

    $res = $this->actingAs($this->usuario)->get(route('pistas.audio', $pista));

    $res->assertOk()
        ->assertHeader('Content-Type', 'audio/mpeg')
        ->assertHeader('Accept-Ranges', 'bytes')
        ->assertHeader('Content-Length', (string) strlen($bytes));
    expect($res->streamedContent())->toBe($bytes);
});

test('el audio de un álbum que no está en sus lugares no existe para él', function () {
    $pista = pistaSubida();
    $pista->album->lugares()->detach();

    $this->actingAs($this->usuario)->get(route('pistas.audio', $pista))->assertNotFound();
    $this->actingAs($this->usuario)->postJson(route('pistas.traer', $pista))->assertNotFound();
    $this->actingAs($this->usuario)->getJson(route('pistas.estado', $pista))->assertNotFound();

    // El admin escucha todo.
    $this->actingAs($this->admin)->get(route('pistas.audio', $pista))->assertOk();
});

test('con Range contesta 206 con el pedazo pedido: así se puede adelantar', function () {
    $pista = pistaSubida();
    $bytes = Storage::disk('local')->get($pista->archivo);
    $total = strlen($bytes);

    $res = $this->actingAs($this->usuario)->get(route('pistas.audio', $pista), ['Range' => 'bytes=1000-1999']);

    $res->assertStatus(206)
        ->assertHeader('Content-Range', "bytes 1000-1999/{$total}")
        ->assertHeader('Content-Length', '1000');
    expect($res->streamedContent())->toBe(substr($bytes, 1000, 1000));
});

test('un rango abierto va hasta el final, y "-N" son los últimos N bytes', function () {
    $pista = pistaSubida();
    $bytes = Storage::disk('local')->get($pista->archivo);
    $total = strlen($bytes);

    $this->actingAs($this->usuario)->get(route('pistas.audio', $pista), ['Range' => 'bytes=5000-'])
        ->assertStatus(206)
        ->assertHeader('Content-Range', 'bytes 5000-'.($total - 1)."/{$total}");

    $res = $this->actingAs($this->usuario)->get(route('pistas.audio', $pista), ['Range' => 'bytes=-500']);
    $res->assertStatus(206);
    expect($res->streamedContent())->toBe(substr($bytes, -500));
});

test('un rango fuera del archivo da 416', function () {
    $pista = pistaSubida();

    $this->actingAs($this->usuario)
        ->get(route('pistas.audio', $pista), ['Range' => 'bytes=999999999-'])
        ->assertStatus(416);
});

test('sin sesión no hay audio', function () {
    $pista = pistaSubida();
    auth()->logout();

    $this->get(route('pistas.audio', $pista))->assertRedirect(route('login'));
});

test('un pendiente no escucha', function () {
    $pista = pistaSubida();

    $this->actingAs(User::factory()->pendiente()->create())
        ->get(route('pistas.audio', $pista))
        ->assertRedirect(route('espera'));
});

test('una pista sólo en la nube contesta 202 para que el reproductor la traiga', function () {
    $pista = pistaEnLaNube();

    $this->actingAs($this->usuario)
        ->get(route('pistas.audio', $pista))
        ->assertStatus(202)
        ->assertJsonPath('estado', 'en_nube');

    $this->actingAs($this->usuario)->postJson(route('pistas.traer', $pista))->assertOk();

    $this->actingAs($this->usuario)->get(route('pistas.audio', $pista))->assertOk();
});

test('descargar el MP3 es sólo para admins', function () {
    $pista = pistaSubida('Zamba de mi esperanza', 3);

    $this->actingAs($this->usuario)->get(route('pistas.descargar', $pista))->assertNotFound();

    $res = $this->actingAs($this->admin)->get(route('pistas.descargar', $pista));
    $res->assertOk();
    expect($res->headers->get('Content-Disposition'))
        ->toContain('attachment')
        ->toContain('03 - Zamba de mi esperanza.mp3');
    expect($res->streamedContent())->toBe(Storage::disk('local')->get($pista->archivo));
});

test('descargar algo que está sólo en la nube lo trae, lo manda y lo borra del servidor', function () {
    $pista = pistaEnLaNube();
    $original = file_get_contents($this->nube.'/CD/01 - Vidala.mp3');

    $res = $this->actingAs($this->admin)->get(route('pistas.descargar', $pista));

    $res->assertOk();
    expect($res->streamedContent())->toBe($original);

    // No quedó nada en el servidor: ni como pista ni como copia temporal.
    expect($pista->fresh()->estaEnElServer())->toBeFalse()
        ->and($pista->fresh()->en_server)->toBeFalse()
        ->and(Storage::disk('local')->allFiles('temporal'))->toBe([])
        ->and(Storage::disk('local')->allFiles('audio'))->toBe([]);
});

test('el ZIP del álbum trae todas las pistas con nombres limpios', function () {
    pistaSubida('Uno', 1, 300);
    pistaSubida('Dos', 2, 310);
    $album = Album::sole();

    $this->actingAs($this->usuario)->get(route('albums.descargar', $album))->assertNotFound();

    $res = $this->actingAs($this->admin)->get(route('albums.descargar', $album));
    $res->assertOk()->assertHeader('Content-Type', 'application/zip');
    expect($res->headers->get('Content-Disposition'))->toContain('Ana - El disco.zip');

    $zip = new ZipArchive;
    $zip->open($res->baseResponse->getFile()->getPathname());
    $nombres = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nombres[] = $zip->getNameIndex($i);
    }
    expect($nombres)->toBe(['01 - Uno.mp3', '02 - Dos.mp3']);
    $zip->close();
});

test('el ZIP pide traer antes lo que está sólo en la nube, y después borra las temporales', function () {
    $pista = pistaEnLaNube();
    $album = $pista->album;

    $this->actingAs($this->admin)
        ->getJson(route('albums.descargar', $album))
        ->assertStatus(409)
        ->assertJsonPath('pistas', [$pista->id]);

    $this->actingAs($this->admin)->postJson(route('pistas.temporal', $pista))->assertOk();
    expect($pista->tieneTemporal())->toBeTrue()
        // Una copia temporal NO cuenta como «en el servidor».
        ->and($pista->estaEnElServer())->toBeFalse();

    $this->actingAs($this->admin)->get(route('albums.descargar', $album))->assertOk();

    expect($pista->fresh()->tieneTemporal())->toBeFalse()
        ->and(Storage::disk('local')->allFiles('audio'))->toBe([]);
});

test('preparar y borrar copias temporales es sólo para admins', function () {
    $pista = pistaEnLaNube();

    $this->actingAs($this->usuario)->postJson(route('pistas.temporal', $pista))->assertNotFound();
    $this->actingAs($this->usuario)->deleteJson(route('pistas.temporal.destroy', $pista))->assertNotFound();
});

test('las copias temporales abandonadas se barren solas', function () {
    $vieja = pistaEnLaNube('01 - Vieja.mp3');
    $this->actingAs($this->admin)->postJson(route('pistas.temporal', $vieja))->assertOk();
    touch(Storage::disk('local')->path($vieja->archivoTemporal()), now()->subHours(7)->getTimestamp());

    $nueva = pistaEnLaNube('02 - Nueva.mp3', 320);
    $this->actingAs($this->admin)->postJson(route('pistas.temporal', $nueva))->assertOk();

    expect($vieja->tieneTemporal())->toBeFalse()
        ->and($nueva->tieneTemporal())->toBeTrue();
});

test('las copias abandonadas se barren con cualquier pedido, aunque nadie prepare otra', function () {
    $disco = Storage::disk('local');
    $vieja = now()->subHours(3)->getTimestamp();

    // Una copia que nadie borró, un .parcial de una bajada que se murió y una recién hecha.
    $disco->put('temporal/pista-1.mp3', 'audio');
    $disco->put('temporal/pista-2.mp3.parcial', 'medio audio');
    $disco->put('temporal/pista-3.mp3', 'audio nuevo');
    touch($disco->path('temporal/pista-1.mp3'), $vieja);
    touch($disco->path('temporal/pista-2.mp3.parcial'), $vieja);

    $this->actingAs($this->usuario)->get(route('inicio'))->assertOk();

    expect($disco->allFiles('temporal'))->toBe(['temporal/pista-3.mp3']);
});

test('el barrido corre a lo sumo cada diez minutos', function () {
    $disco = Storage::disk('local');
    $this->actingAs($this->usuario)->get(route('inicio'))->assertOk();

    $disco->put('temporal/pista-1.mp3', 'audio');
    touch($disco->path('temporal/pista-1.mp3'), now()->subHours(3)->getTimestamp());

    // Recién se barrió: este pedido no vuelve a mirar el disco.
    $this->actingAs($this->usuario)->get(route('inicio'))->assertOk();
    expect($disco->exists('temporal/pista-1.mp3'))->toBeTrue();

    $this->travel(11)->minutes();
    $this->actingAs($this->usuario)->get(route('inicio'))->assertOk();
    expect($disco->exists('temporal/pista-1.mp3'))->toBeFalse();
});
