<?php

use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\PlaylistBloque;
use App\Models\PlaylistItem;
use App\Models\Script;
use App\Models\User;
use App\Scripts\CopiarPlaylist;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Exportar e importar: cada uno saca lo suyo a un JSON y lo vuelve a cargar
 * como copias propias y privadas.
 */

beforeEach(function () {
    $this->duenio = User::factory()->create(['name' => 'Lucía']);
    $this->otro = User::factory()->create();
    $this->album = Album::factory()->create(['titulo' => 'Mantras']);
    $this->pistas = Pista::factory()->count(3)->for($this->album)->sequence(
        ['titulo' => 'Uno', 'duracion_seg' => 300],
        ['titulo' => 'Dos', 'duracion_seg' => 200],
        ['titulo' => 'Tres', 'duracion_seg' => 100],
    )->create();
    $this->lugar = enLugar($this->duenio, $this->otro, $this->album);

    // Una carpeta con una sesión: un tema, una pausa con nota, una parte y un grupo adentro (anidado).
    $this->carpeta = Carpeta::factory()->for($this->duenio)->create(['nombre' => 'Retiro']);
    $this->sesion = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Sesión 1', 'carpeta_id' => $this->carpeta->id, 'descripcion' => 'La primera']);
    $this->sesion->agregar([$this->pistas[0]->id]);
    $this->sesion->agregarPausa(30, null, 'Respirar');
    $this->sesion->items()->create(['pista_id' => $this->pistas[1]->id, 'desde_seg' => 10, 'hasta_seg' => 90, 'posicion' => 3]);

    $this->interno = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Interno', 'es_grupo' => true]);
    $this->interno->agregar([$this->pistas[2]->id]);
    $this->grupo = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Apertura', 'es_grupo' => true]);
    $this->grupo->agregar([$this->pistas[0]->id]);
    $this->grupo->insertarGrupo($this->interno);
    $this->sesion->insertarGrupo($this->grupo);

    $this->script = Script::factory()->for($this->duenio)->create(['nombre' => 'Guion', 'notas_inicio' => 'Bienvenida']);
    app(CopiarPlaylist::class)($this->script, $this->sesion);
    $this->script->lineas()->first()->update(['comentario' => 'Despacio']);
});

/** Lo que bajó la respuesta, como lo leería quien lo importa. */
function archivoDe($respuesta): UploadedFile
{
    return UploadedFile::fake()->createWithContent('puya.json', $respuesta->getContent());
}

test('exportar todo lo mío baja un JSON con carpetas, playlists, grupos y scripts', function () {
    $respuesta = $this->actingAs($this->duenio)->get(route('respaldo.exportar'))->assertOk();

    expect($respuesta->headers->get('Content-Disposition'))->toContain(rawurlencode('Puya - Todo lo de Lucía - '))
        ->and($respuesta->headers->get('Content-Type'))->toContain('application/json');

    $datos = json_decode($respuesta->getContent(), true);

    expect($datos['formato'])->toBe('puya')
        ->and($datos['tipo'])->toBe('exportacion')
        ->and($datos['resumen'])->toBe(['carpetas' => 1, 'playlists' => 1, 'grupos' => 2, 'scripts' => 1])
        ->and($datos['playlists'][0])->not->toHaveKey('user_id')
        ->and($datos['playlists'][0])->not->toHaveKey('lugares')
        ->and($datos['pistas'][(string) $this->pistas[0]->id]['titulo'])->toBe('Uno')
        ->and($datos['pistas'][(string) $this->pistas[0]->id]['album'])->toBe('Mantras');
});

test('ida y vuelta: lo importado queda igual, de quien importa y privado', function () {
    $archivo = archivoDe($this->actingAs($this->duenio)->get(route('respaldo.exportar')));

    $this->actingAs($this->otro)->post(route('respaldo.importar'), ['archivo' => $archivo])
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Se importaron 1 playlist, 2 grupos, 1 carpeta y 1 script. Lo importado es tuyo y privado.']);

    $carpeta = Carpeta::query()->where('user_id', $this->otro->id)->sole();
    $sesion = Playlist::query()->where('user_id', $this->otro->id)->where('nombre', 'Sesión 1')->sole();

    expect($carpeta->nombre)->toBe('Retiro')
        ->and($carpeta->lugares()->count())->toBe(0)
        ->and($sesion->carpeta_id)->toBe($carpeta->id)
        ->and($sesion->descripcion)->toBe('La primera')
        ->and($sesion->lugares()->count())->toBe(0)
        ->and(Playlist::query()->where('user_id', $this->otro->id)->where('es_grupo', true)->pluck('nombre')->sort()->values()->all())
        ->toBe(['Apertura', 'Interno']);

    // Los mismos ítems, en el mismo orden, con los bloques anidados igual que antes.
    $original = $this->sesion->estado();
    $copia = $sesion->estado();
    $sinIds = fn (array $e) => array_map(fn (array $i) => [
        $i['pista_id'], $i['desde_seg'], $i['hasta_seg'], $i['pausa_seg'], $i['pausa_nota'],
        $i['bloque_id'] === null ? null : PlaylistBloque::query()->find($i['bloque_id'])->nombre,
    ], $e['items']);

    expect($sinIds($copia))->toBe($sinIds($original))
        ->and(array_column($copia['bloques'], 'nombre'))->toBe(['Apertura', 'Interno'])
        ->and(PlaylistBloque::query()->find($copia['bloques'][1]['id'])->padre_id)->toBe($copia['bloques'][0]['id']);

    $script = Script::query()->where('user_id', $this->otro->id)->sole();
    $bloque = $script->bloques()->sole();

    expect($script->notas_inicio)->toBe('Bienvenida')
        ->and($bloque->playlist_id)->toBe($sesion->id)
        ->and($bloque->lineas()->count())->toBe(5)
        ->and($bloque->lineas()->first()->comentario)->toBe('Despacio');
});

test('los temas que quien importa no puede escuchar quedan afuera y se avisa', function () {
    $archivo = archivoDe($this->actingAs($this->duenio)->get(route('playlists.exportar', $this->sesion)));
    $sinLugar = User::factory()->create();

    $this->actingAs($sinLugar)->post(route('respaldo.importar'), ['archivo' => $archivo])
        ->assertInertiaFlash('toast.type', 'warning');

    $copia = Playlist::query()->where('user_id', $sinLugar->id)->sole();

    // Quedó sólo la pausa; los bloques, vacíos, se fueron.
    expect($copia->items()->pluck('pausa_seg')->all())->toBe([30])
        ->and($copia->bloques()->count())->toBe(0);
});

test('un tema que cambió de id se encuentra por su archivo', function () {
    $archivo = json_decode($this->actingAs($this->duenio)->get(route('playlists.exportar', $this->interno))->getContent(), true);

    // Como si viniera de otra instalación: el id no existe acá, pero el archivo (hash) sí.
    $viejo = (string) $this->pistas[2]->id;
    $archivo['pistas']['999'] = $archivo['pistas'][$viejo];
    unset($archivo['pistas'][$viejo]);
    $archivo['playlists'][0]['items'][0]['pista_id'] = 999;

    $this->actingAs($this->otro)->post(route('respaldo.importar'), [
        'archivo' => UploadedFile::fake()->createWithContent('x.json', json_encode($archivo)),
    ])->assertInertiaFlash('toast.type', 'success');

    expect(Playlist::query()->where('user_id', $this->otro->id)->sole()->items()->value('pista_id'))->toBe($this->pistas[2]->id);
});

test('se importa sólo lo elegido', function () {
    $archivo = archivoDe($this->actingAs($this->duenio)->get(route('respaldo.exportar')));

    $this->actingAs($this->otro)->post(route('respaldo.importar'), [
        'archivo' => $archivo,
        'elegidos' => ['playlists' => [$this->grupo->id], 'carpetas' => [], 'scripts' => []],
    ])->assertInertiaFlash('toast.message', 'Se importó 1 grupo. Lo importado es tuyo y privado.');

    expect(Playlist::query()->where('user_id', $this->otro->id)->pluck('nombre')->all())->toBe(['Apertura'])
        ->and(Carpeta::query()->where('user_id', $this->otro->id)->count())->toBe(0);
});

test('exportar una playlist suelta no lleva su carpeta; una carpeta lleva sus playlists', function () {
    $datos = json_decode($this->actingAs($this->duenio)->get(route('playlists.exportar', $this->sesion))->getContent(), true);
    expect($datos['carpetas'])->toBe([])
        ->and($datos['playlists'][0]['carpeta_id'])->toBeNull();

    $datos = json_decode($this->actingAs($this->duenio)->get(route('carpetas.exportar', $this->carpeta))->getContent(), true);
    expect(array_column($datos['playlists'], 'nombre'))->toBe(['Sesión 1'])
        ->and($datos['playlists'][0]['carpeta_id'])->toBe($this->carpeta->id);

    $datos = json_decode($this->actingAs($this->duenio)->get(route('scripts.exportar', $this->script))->getContent(), true);
    expect(array_column($datos['scripts'], 'nombre'))->toBe(['Guion']);
});

test('no se exporta lo que no se ve', function () {
    $ajeno = User::factory()->create();

    $this->actingAs($ajeno)->get(route('playlists.exportar', $this->sesion))->assertNotFound();
    $this->actingAs($ajeno)->get(route('carpetas.exportar', $this->carpeta))->assertNotFound();
    $this->actingAs($ajeno)->get(route('scripts.exportar', $this->script))->assertNotFound();
});

test('un archivo que no es de Puya, dañado o de una versión nueva se rechaza', function (string $contenido, string $error) {
    $this->actingAs($this->otro)->post(route('respaldo.importar'), [
        'archivo' => UploadedFile::fake()->createWithContent('x.json', $contenido),
    ])->assertSessionHasErrors(['archivo' => $error]);

    expect(Playlist::query()->where('user_id', $this->otro->id)->count())->toBe(0);
})->with([
    'no es JSON' => ['hola', 'No es un archivo de Puya.'],
    'otro JSON' => ['{"a": 1}', 'No es un archivo de Puya.'],
    'más nuevo' => ['{"formato": "puya", "version": 99}', 'El archivo es de una versión de Puya más nueva: no se puede leer.'],
    'dañado' => ['{"formato": "puya", "version": 1, "tipo": "exportacion", "creado": "2026-12-23T00:00:00Z", "pistas": [], "carpetas": [], "scripts": [], "playlists": [{"id": 1}]}', 'El archivo está dañado o incompleto: no se puede importar.'],
]);

test('la página muestra cuánto tiene cada uno', function () {
    $this->actingAs($this->duenio)->get(route('respaldo'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Respaldo')
            ->where('mio', ['carpetas' => 1, 'playlists' => 1, 'grupos' => 2, 'scripts' => 1]));
});

test('una pausa importada conserva su nota y una parte su tramo', function () {
    $archivo = archivoDe($this->actingAs($this->duenio)->get(route('playlists.exportar', $this->sesion)));
    $this->actingAs($this->otro)->post(route('respaldo.importar'), ['archivo' => $archivo]);

    $items = Playlist::query()->where('user_id', $this->otro->id)->sole()->items()->get();

    expect($items->firstWhere('pausa_seg', 30)?->pausa_nota)->toBe('Respirar')
        ->and($items->first(fn (PlaylistItem $i) => $i->desde_seg === 10)?->hasta_seg)->toBe(90);
});
