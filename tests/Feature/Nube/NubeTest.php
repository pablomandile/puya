<?php

use App\Models\Album;
use App\Models\Fuente;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\User;
use App\Nube\Lectores\LectorRclone;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Mp3DePrueba;

/**
 * La «nube» de estos tests es una carpeta temporal leída con el LectorLocal:
 * el mismo código de importación que en producción corre sobre rclone.
 */
beforeEach(function () {
    Storage::fake('local');
    $this->admin = User::factory()->admin()->create();

    $this->nube = sys_get_temp_dir().'/puya-nube-'.uniqid();
    File::makeDirectory($this->nube);

    $this->fuente = Fuente::create(['nombre' => 'OneDrive', 'tipo' => Fuente::TIPO_LOCAL, 'ruta' => $this->nube]);
});

afterEach(function () {
    File::deleteDirectory($this->nube);
});

/**
 * Deja un MP3 de prueba en la «nube».
 *
 * @param  array<string, string>  $tags
 */
function enLaNube(string $ruta, array $tags = [], bool $conPortada = false, int $frames = 200): void
{
    $destino = test()->nube.'/'.$ruta;
    File::ensureDirectoryExists(dirname($destino));
    copy(Mp3DePrueba::crear($tags, $conPortada, $frames)->getRealPath(), $destino);
}

function tapaEnLaNube(string $ruta): void
{
    $imagen = imagecreatetruecolor(500, 500);
    imagefill($imagen, 0, 0, (int) imagecolorallocate($imagen, 30, 20, 50));
    File::ensureDirectoryExists(dirname(test()->nube.'/'.$ruta));
    imagejpeg($imagen, test()->nube.'/'.$ruta);
}

function importar(string $carpeta)
{
    return test()->actingAs(test()->admin)
        ->postJson(route('admin.nube.importar', test()->fuente), ['carpeta' => $carpeta]);
}

function leerTodo(Album $album): void
{
    $ids = $album->pistas()->whereNull('tags_leidos_en')->pluck('id')->all();

    test()->actingAs(test()->admin)
        ->postJson(route('admin.nube.leer', $album), ['pistas' => $ids])
        ->assertOk();
}

$cd = fn (string $titulo, int $n) => [
    'title' => $titulo,
    'artist' => 'Coro de Tarpa',
    'album' => 'Cantos de la montaña',
    'year' => '2021',
    'genre' => 'Coral',
    'track_number' => (string) $n,
];

test('las pantallas de la nube son sólo para admins (404)', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.nube'))->assertNotFound();
    $this->get(route('admin.nube.explorar', $this->fuente))->assertNotFound();
    $this->postJson(route('admin.nube.importar', $this->fuente), ['carpeta' => ''])->assertNotFound();
});

test('en producción no se puede conectar una carpeta del disco', function () {
    $this->app['env'] = 'production';
    // Fuera de «testing», Laravel vuelve a exigir el token CSRF (daría 419).
    $this->withoutMiddleware(PreventRequestForgery::class);

    $this->actingAs($this->admin)
        ->post(route('admin.nube.store'), ['nombre' => 'Disco', 'tipo' => 'local', 'ruta' => '/home'])
        ->assertSessionHasErrors('tipo');

    $this->actingAs($this->admin)
        ->post(route('admin.nube.store'), ['nombre' => 'OneDrive', 'tipo' => 'rclone', 'ruta' => 'onedrive:Tarpa'])
        ->assertSessionHasNoErrors();
});

test('una nube por rclone sólo acepta un remoto con nombre', function (string $ruta) {
    // Un camino suelto lee el disco del servidor; `:http,...:` o `remoto,x=y:`
    // arman conexiones al vuelo; `-x` es una opción; `..` sale de la carpeta.
    $this->actingAs($this->admin)
        ->post(route('admin.nube.store'), ['nombre' => 'Mala', 'tipo' => 'rclone', 'ruta' => $ruta])
        ->assertSessionHasErrors('ruta');

    expect(Fuente::query()->where('nombre', 'Mala')->exists())->toBeFalse();
})->with(['/home', 'config', ':local:/', ':http,url=http://x:', '-x:', '--config=/x:', 'onedrive,a=b:', 'C:/x', 'onedrive:../x', 'onedrive:a/../../b']);

test('los remotos de rclone de siempre siguen valiendo', function (string $ruta) {
    $this->actingAs($this->admin)
        ->post(route('admin.nube.store'), ['nombre' => 'Buena', 'tipo' => 'rclone', 'ruta' => $ruta])
        ->assertSessionHasNoErrors();
})->with(['onedrive:', 'onedrive:Tarpa', 'mi_nube:Discos/Tarpa 2024', 'one.drive-2:x']);

test('rclone se niega a usar una raíz que no es un remoto aunque esté en la base', function () {
    $lector = app(LectorRclone::class);

    expect($lector->verificar('/home'))->toContain('remoto de rclone')
        ->and(fn () => $lector->contenido(':local:/', ''))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $lector->contenido('onedrive:Tarpa', '../otra'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $lector->traer('onedrive:', '../../x.mp3', sys_get_temp_dir().'/x.mp3'))->toThrow(InvalidArgumentException::class);
});

test('en producción una carpeta local de la base no se lee', function () {
    $this->app['env'] = 'production';

    expect(fn () => $this->fuente->lector())->toThrow(RuntimeException::class);
});

test('explorar no sale de la carpeta de la nube', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.nube.explorar', [$this->fuente, 'ruta' => '../']))
        ->assertNotFound();

    $this->actingAs($this->admin)
        ->postJson(route('admin.nube.importar', $this->fuente), ['carpeta' => 'Cantos/../../x'])
        ->assertJsonValidationErrors('carpeta');
});

test('probar la conexión dice qué pasa', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.nube.probar', $this->fuente))
        ->assertInertiaFlash('toast.type', 'success');

    $rota = Fuente::create(['nombre' => 'Rota', 'tipo' => 'local', 'ruta' => $this->nube.'/no-existe']);

    $this->actingAs($this->admin)
        ->post(route('admin.nube.probar', $rota))
        ->assertInertiaFlash('toast.type', 'error');
});

test('explorar muestra las carpetas y marca las que ya están en la biblioteca', function () use ($cd) {
    enLaNube('Cantos/01 - Uno.mp3', $cd('Uno', 1));
    enLaNube('Otro disco/01.mp3');
    importar('Cantos')->assertOk();

    $this->actingAs($this->admin)
        ->get(route('admin.nube.explorar', $this->fuente))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('admin/Explorar')
            ->where('subcarpetas.0.nombre', 'Cantos')
            ->whereNot('subcarpetas.0.album', null)
            ->where('subcarpetas.1.nombre', 'Otro disco')
            ->where('subcarpetas.1.album', null));

    $this->actingAs($this->admin)
        ->get(route('admin.nube.explorar', [$this->fuente, 'ruta' => 'Cantos']))
        ->assertInertia(fn ($p) => $p->where('mp3', 1)->whereNot('esteAlbum', null));
});

test('importar registra el álbum sin bajar los MP3, con la tapa de la carpeta', function () {
    enLaNube('Cantos/01 - Zamba.mp3');
    enLaNube('Cantos/02 - Vidala.mp3', frames: 210);
    tapaEnLaNube('Cantos/cover.jpg');

    importar('Cantos')
        ->assertOk()
        ->assertJsonPath('nuevas', 2)
        ->assertJsonCount(2, 'pendientes');

    $album = Album::sole();
    expect($album->fuente_id)->toBe($this->fuente->id)
        ->and($album->ruta_en_nube)->toBe('Cantos')
        ->and($album->titulo)->toBe('Cantos')
        ->and($album->portada_origen)->toBe(Album::PORTADA_CARPETA);

    expect(Pista::orderBy('id')->get(['titulo', 'numero', 'en_server', 'en_nube'])->toArray())->toBe([
        ['titulo' => 'Zamba', 'numero' => 1, 'en_server' => false, 'en_nube' => true],
        ['titulo' => 'Vidala', 'numero' => 2, 'en_server' => false, 'en_nube' => true],
    ]);

    // Nada de audio en el servidor todavía.
    expect(Storage::disk('local')->allFiles('audio'))->toBe([]);
});

test('volver a importar la carpeta suma sólo lo nuevo', function () {
    enLaNube('Cantos/01.mp3');
    importar('Cantos')->assertJsonPath('nuevas', 1);

    enLaNube('Cantos/02.mp3', frames: 210);
    importar('Cantos')->assertJsonPath('nuevas', 1);
    importar('Cantos')->assertJsonPath('nuevas', 0);

    expect(Album::count())->toBe(1)->and(Pista::count())->toBe(2);
});

test('un CD doble en subcarpetas entra como un solo álbum', function () {
    enLaNube('Doble/CD1/01.mp3');
    enLaNube('Doble/CD2/01.mp3', frames: 210);

    importar('Doble')->assertJsonPath('nuevas', 2);

    expect(Album::count())->toBe(1);
});

test('una carpeta sin MP3 no se importa', function () {
    tapaEnLaNube('Vacia/tapa.jpg');

    importar('Vacia')->assertUnprocessable()->assertJsonValidationErrors('carpeta');
    expect(Album::count())->toBe(0);
});

test('leer los tags completa las pistas y el álbum', function () use ($cd) {
    enLaNube('Cantos/01.mp3', $cd('Zamba del alba', 1), conPortada: true);
    enLaNube('Cantos/02.mp3', $cd('Vidala', 2), frames: 400);
    importar('Cantos');

    $album = Album::sole();
    leerTodo($album);
    $album->refresh();

    expect($album)
        ->titulo->toBe('Cantos de la montaña')
        ->interprete->toBe('Coro de Tarpa')
        ->anio->toBe(2021)
        ->genero->toBe('Coral')
        ->portada_origen->toBe(Album::PORTADA_EMBEBIDA);

    $pistas = $album->pistas()->get();
    expect($pistas->pluck('titulo')->all())->toBe(['Zamba del alba', 'Vidala'])
        // La duración sale del tamaño real, no del pedazo leído.
        ->and($pistas->pluck('duracion_seg')->all())->toBe([5, 10])
        ->and($pistas->whereNull('tags_leidos_en'))->toHaveCount(0);
});

test('lo que el admin corrigió no lo pisa una lectura posterior', function () use ($cd) {
    enLaNube('Cantos/01.mp3', $cd('Zamba', 1));
    importar('Cantos');
    $album = Album::sole();

    $this->actingAs($this->admin)->patch(route('albums.update', $album), ['titulo' => 'Mi título', 'interprete' => 'Mi coro']);
    leerTodo($album);

    expect($album->fresh())->titulo->toBe('Mi título')->interprete->toBe('Mi coro');
});

test('renombrar un álbum de la nube no lo duplica al reimportar', function () {
    enLaNube('Cantos/01.mp3');
    importar('Cantos');
    $album = Album::sole();

    $this->actingAs($this->admin)->patch(route('albums.update', $album), ['titulo' => 'Otro nombre']);
    importar('Cantos')->assertJsonPath('nuevas', 0);

    expect(Album::count())->toBe(1);
});

test('traer una pista la deja en el servidor, y cualquier aprobado que la ve puede pedirlo', function () {
    enLaNube('Cantos/01.mp3');
    importar('Cantos');
    $pista = Pista::sole();
    $oyente = User::factory()->create();
    enLugar($oyente, $pista->album);

    $this->actingAs($oyente)
        ->getJson(route('pistas.estado', $pista))
        ->assertJson(['enServer' => false, 'enNube' => true]);

    $this->actingAs($oyente)
        ->postJson(route('pistas.traer', $pista))
        ->assertOk()
        ->assertJson(['estado' => 'listo']);

    Storage::disk('local')->assertExists($pista->archivo);
    expect(Storage::disk('local')->get($pista->archivo))->toBe(file_get_contents($this->nube.'/Cantos/01.mp3'))
        ->and($pista->fresh()->en_server)->toBeTrue();
});

test('un pendiente no puede traer nada', function () {
    enLaNube('Cantos/01.mp3');
    importar('Cantos');

    $this->actingAs(User::factory()->pendiente()->create())
        ->postJson(route('pistas.traer', Pista::sole()))
        ->assertForbidden();
});

test('si la nube ya no tiene el archivo, traer falla sin dejar basura', function () {
    enLaNube('Cantos/01.mp3');
    importar('Cantos');
    unlink($this->nube.'/Cantos/01.mp3');

    $this->actingAs($this->admin)->postJson(route('pistas.traer', Pista::sole()))->assertStatus(502);

    expect(Storage::disk('local')->allFiles('audio'))->toBe([]);
});

test('liberar borra las copias del servidor y deja el álbum en la biblioteca', function () {
    enLaNube('Cantos/01.mp3');
    importar('Cantos');
    $pista = Pista::sole();
    $this->actingAs($this->admin)->postJson(route('pistas.traer', $pista))->assertOk();

    $this->actingAs($this->admin)->post(route('albums.liberar', $pista->album))->assertRedirect();

    Storage::disk('local')->assertMissing($pista->archivo);
    expect($pista->fresh()->en_server)->toBeFalse()
        ->and(Album::count())->toBe(1)
        ->and(file_exists($this->nube.'/Cantos/01.mp3'))->toBeTrue();
});

test('liberar no toca lo que se subió a mano (no tiene copia en la nube)', function () {
    $this->actingAs($this->admin)->post(route('admin.subir.store'), [
        'archivo' => Mp3DePrueba::crear(['title' => 'Subido', 'album' => 'A mano', 'artist' => 'X']),
    ], ['Accept' => 'application/json'])->assertCreated();
    $pista = Pista::sole();

    $this->actingAs($this->admin)->post(route('albums.liberar', $pista->album));

    Storage::disk('local')->assertExists($pista->archivo);
});

test('quitar la nube saca sus álbumes y sus copias, pero no toca la nube', function () {
    enLaNube('Cantos/01.mp3');
    importar('Cantos');
    $pista = Pista::sole();
    $this->actingAs($this->admin)->postJson(route('pistas.traer', $pista))->assertOk();

    $this->actingAs($this->admin)->delete(route('admin.nube.destroy', $this->fuente))->assertRedirect();

    expect(Album::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles('audio'))->toBe([])
        ->and(file_exists($this->nube.'/Cantos/01.mp3'))->toBeTrue();
});

test('en la página del álbum se ve dónde está cada pista', function () {
    enLaNube('Cantos/01.mp3');
    enLaNube('Cantos/02.mp3', frames: 210);
    importar('Cantos');
    $primera = Pista::orderBy('id')->first();
    $this->actingAs($this->admin)->postJson(route('pistas.traer', $primera))->assertOk();
    $oyente = User::factory()->create();
    enLugar($oyente, $primera->album);

    $this->actingAs($oyente)
        ->get(route('albums.show', $primera->album))
        ->assertInertia(fn ($p) => $p
            ->where('album.nube', 'OneDrive')
            ->where('pistas.0.enServer', true)
            ->where('pistas.1.enServer', false)
            ->where('pistas.1.enNube', true)
            ->missing('pistas.0.tags._album'));
});

test('un álbum importado de la nube se ve en todos los Centros, no en los Anexos', function () {
    $centro = Lugar::factory()->create();
    $anexo = Lugar::factory()->anexo()->create();
    enLaNube('Cantos/01 - Uno.mp3');

    importar('Cantos')->assertOk();

    expect(Album::sole()->lugares()->pluck('lugares.id')->all())->toBe([$centro->id]);
});
