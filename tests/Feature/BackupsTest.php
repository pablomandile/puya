<?php

use App\Backups\Backups;
use App\Models\Actividad;
use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;
use App\Scripts\CopiarPlaylist;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Los backups de toda la app: se hacen solos cada tantos días, se guardan los
 * últimos, y el superadmin restaura todo o una parte sin borrar lo nuevo.
 */

beforeEach(function () {
    Storage::fake('local');

    $this->su = User::factory()->admin()->create();
    $this->duenio = User::factory()->create();
    $this->album = Album::factory()->create();
    $this->pistas = Pista::factory()->count(3)->for($this->album)->create();
    $this->lugar = enLugar($this->duenio, $this->album);

    $this->playlist = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Mañana']);
    $this->playlist->agregar($this->pistas->modelKeys());
    $this->playlist->lugares()->sync([$this->lugar->id]);

    $this->backups = app(Backups::class);
});

/** El archivo del backup más nuevo. */
function ultimoBackup(): string
{
    return app(Backups::class)->listar()[0]['archivo'];
}

test('el automático se hace cuando pasaron los días, no antes, y no si está apagado', function () {
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(7, 23));

    expect($this->backups->siCorresponde())->not->toBeNull()
        ->and($this->backups->siCorresponde())->toBeNull();

    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(7, 23));
    expect($this->backups->siCorresponde())->toBeNull();

    $this->travelTo(now()->setDate(2026, 12, 11)->setTime(7, 23));
    expect($this->backups->proximo()?->toDateString())->toBe('2026-12-11')
        ->and($this->backups->siCorresponde())->not->toBeNull();

    $this->backups->programar(['activo' => false, 'cada_dias' => 10, 'guardar' => 10]);
    $this->travelTo(now()->setDate(2027, 1, 30));

    expect($this->backups->siCorresponde())->toBeNull()
        ->and($this->backups->proximo())->toBeNull()
        ->and(array_column($this->backups->listar(), 'motivo'))->toBe(['automatico', 'automatico']);
});

test('se guardan sólo los últimos', function () {
    $this->backups->programar(['activo' => true, 'cada_dias' => 1, 'guardar' => 3]);

    foreach (range(1, 5) as $dia) {
        $this->travelTo(now()->setDate(2026, 12, $dia)->setTime(7, 23));
        $this->backups->siCorresponde();
    }

    expect(array_column($this->backups->listar(), 'creado'))->toBe([
        '2026-12-05T07:23:00Z', '2026-12-04T07:23:00Z', '2026-12-03T07:23:00Z',
    ]);
});

test('dos en el mismo segundo no se pisan', function () {
    $this->travelTo(now()->setTime(7, 23, 0));

    $uno = $this->backups->hacer(Backups::MANUAL);
    $dos = $this->backups->hacer(Backups::MANUAL);

    expect($uno)->not->toBe($dos)
        ->and(array_column($this->backups->listar(), 'archivo'))->toBe([$dos, $uno]);
});

test('el backup lleva dueños, lugares y desmarcados', function () {
    $item = $this->playlist->items()->first();
    $this->actingAs($this->duenio)->putJson(route('playlists.marcar', [$this->playlist, $item]), ['marcada' => false]);

    $datos = $this->backups->leer($this->backups->hacer(Backups::MANUAL));
    $p = $datos['playlists'][0];

    expect($datos['tipo'])->toBe('backup')
        ->and($datos['motivo'])->toBe('manual')
        ->and($p['user_id'])->toBe($this->duenio->id)
        ->and($p['lugares'])->toBe([$this->lugar->id])
        ->and($p['desmarcados'])->toBe([[$this->duenio->id, $item->id]]);
});

test('restaurar una playlist cambiada la deja como estaba, y se puede deshacer', function () {
    $archivo = $this->backups->hacer(Backups::MANUAL);

    $this->playlist->items()->first()->delete();
    $this->playlist->update(['nombre' => 'Tarde']);
    $this->playlist->lugares()->detach();

    $this->actingAs($this->su)->get(route('admin.backups.show', $archivo))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Restaurar')
            ->where('contenido.playlists.0.estado', 'cambio')
            ->where('contenido.playlists.0.ahora', 'Tarde')
            // La barra lateral sigue con las playlists de verdad, no con las del backup.
            ->where('playlists', fn ($ps) => collect($ps)->every(fn ($p) => ! isset($p['estado']))));

    $this->actingAs($this->su)->post(route('admin.backups.restaurar', $archivo), [
        'carpetas' => [], 'playlists' => [$this->playlist->id], 'scripts' => [],
    ])->assertRedirect(route('admin.backups'))
        ->assertInertiaFlash('toast.type', 'success');

    $this->playlist->refresh();
    expect($this->playlist->nombre)->toBe('Mañana')
        ->and($this->playlist->items()->pluck('pista_id')->all())->toBe($this->pistas->modelKeys())
        ->and($this->playlist->lugares()->pluck('lugares.id')->all())->toBe([$this->lugar->id]);

    $cambio = $this->playlist->paraDeshacer();
    expect($cambio->descripcion)->toStartWith('Restauró el backup del ');

    $this->actingAs($this->su)->post(route('playlists.deshacer', $this->playlist), ['cambio' => $cambio->id]);

    expect($this->playlist->refresh()->nombre)->toBe('Tarde')
        ->and($this->playlist->items()->count())->toBe(2);
});

test('lo borrado vuelve con su mismo id, y lo creado después sigue ahí', function () {
    $carpeta = Carpeta::factory()->for($this->duenio)->create(['nombre' => 'Retiro']);
    $carpeta->lugares()->sync([$this->lugar->id]);
    $sesion = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Sesión 1', 'carpeta_id' => $carpeta->id]);
    $sesion->agregar([$this->pistas[0]->id]);
    $grupo = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Apertura', 'es_grupo' => true]);
    $grupo->agregar([$this->pistas[1]->id]);
    $sesion->insertarGrupo($grupo);
    $script = Script::factory()->for($this->duenio)->create(['nombre' => 'Guion']);
    app(CopiarPlaylist::class)($script, $sesion);

    $archivo = $this->backups->hacer(Backups::MANUAL);
    $estado = $sesion->estado();

    $carpeta->delete();
    $sesion->delete();
    $script->delete();
    $nueva = Playlist::factory()->for($this->duenio)->create(['nombre' => 'Nueva']);

    $this->actingAs($this->su)->get(route('admin.backups.show', $archivo))
        ->assertInertia(fn (Assert $page) => $page
            ->where('contenido.carpetas.0.estado', 'borrada')
            ->where('contenido.scripts.0.estado', 'borrada')
            ->where('contenido.playlists', fn ($ps) => collect($ps)->pluck('estado', 'nombre')->all() === [
                'Mañana' => 'igual', 'Sesión 1' => 'borrada', 'Apertura' => 'igual',
            ]));

    $this->actingAs($this->su)->post(route('admin.backups.restaurar', $archivo), [
        'carpetas' => [$carpeta->id], 'playlists' => [$sesion->id], 'scripts' => [$script->id],
    ])->assertSessionHasNoErrors();

    $vuelta = Playlist::query()->findOrFail($sesion->id);
    expect($vuelta->carpeta_id)->toBe($carpeta->id)
        ->and($vuelta->user_id)->toBe($this->duenio->id)
        ->and($vuelta->estado()['items'])->toBe($estado['items'])
        ->and($vuelta->estado()['bloques'])->toBe($estado['bloques'])
        ->and(Carpeta::query()->findOrFail($carpeta->id)->lugares()->pluck('lugares.id')->all())->toBe([$this->lugar->id])
        ->and(Script::query()->findOrFail($script->id)->bloques()->sole()->playlist_id)->toBe($sesion->id)
        ->and(Script::query()->findOrFail($script->id)->lineas()->count())->toBe(2)
        ->and(Playlist::query()->whereKey($nueva->id)->exists())->toBeTrue();

    // Antes de restaurar se guardó cómo estaba todo.
    expect(array_column($this->backups->listar(), 'motivo'))->toBe(['antes-de-restaurar', 'manual'])
        ->and(Actividad::query()->where('sujeto_tipo', 'backup')->value('descripcion'))->toStartWith('Restauró el backup del ');
});

test('un tema que ya no está en el catálogo no vuelve y se avisa', function () {
    $archivo = $this->backups->hacer(Backups::MANUAL);
    $this->pistas[0]->delete();

    $this->actingAs($this->su)->post(route('admin.backups.restaurar', $archivo), [
        'carpetas' => [], 'playlists' => [$this->playlist->id], 'scripts' => [],
    ])->assertInertiaFlash('toast.type', 'warning');

    expect($this->playlist->items()->count())->toBe(2);
});

test('hay que elegir algo para restaurar', function () {
    $archivo = $this->backups->hacer(Backups::MANUAL);

    $this->actingAs($this->su)->post(route('admin.backups.restaurar', $archivo), [
        'carpetas' => [], 'playlists' => [], 'scripts' => [],
    ])->assertSessionHasErrors('elegidos');
});

test('la página lista los backups con su programa', function () {
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(7, 23));
    $this->actingAs($this->su)->post(route('admin.backups.store'))->assertInertiaFlash('toast.message', 'Se hizo el backup.');

    $this->actingAs($this->su)->get(route('admin.backups'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Backups')
            ->where('backups.0.motivo', 'manual')
            ->where('backups.0.resumen', ['carpetas' => 0, 'playlists' => 1, 'grupos' => 0, 'scripts' => 0])
            ->where('programa', ['activo' => true, 'cada_dias' => 10, 'guardar' => 10])
            ->where('proximo', '2026-12-01'));
});

test('cambiar el programa', function () {
    $this->actingAs($this->su)->patch(route('admin.backups.programar'), ['activo' => true, 'cada_dias' => 7, 'guardar' => 5])
        ->assertInertiaFlash('toast.message', 'Listo: un backup cada 7 días, y se guardan los últimos 5.');

    expect($this->backups->programa())->toBe(['activo' => true, 'cada_dias' => 7, 'guardar' => 5]);

    $this->actingAs($this->su)->patch(route('admin.backups.programar'), ['activo' => true, 'cada_dias' => 0, 'guardar' => 5])
        ->assertSessionHasErrors('cada_dias');
});

test('descargar, borrar y subir un backup', function () {
    $archivo = $this->backups->hacer(Backups::MANUAL);

    $bajado = $this->actingAs($this->su)->get(route('admin.backups.descargar', $archivo))->assertOk();
    $contenido = file_get_contents($bajado->baseResponse->getFile()->getPathname());

    $this->actingAs($this->su)->delete(route('admin.backups.destroy', $archivo));
    expect($this->backups->listar())->toBe([]);

    $this->actingAs($this->su)->post(route('admin.backups.subir'), [
        'archivo' => UploadedFile::fake()->createWithContent('b.json', $contenido),
    ])->assertSessionHasNoErrors();

    $subido = $this->backups->listar()[0];
    expect($subido['motivo'])->toBe('subido')
        ->and($subido['original'])->not->toBeNull();

    // Una exportación no es un backup.
    $exportado = $this->actingAs($this->duenio)->get(route('respaldo.exportar'))->getContent();
    $this->actingAs($this->su)->post(route('admin.backups.subir'), [
        'archivo' => UploadedFile::fake()->createWithContent('e.json', $exportado),
    ])->assertSessionHasErrors('archivo');
});

test('sólo el superadmin, y nunca un nombre que no sea de backup', function () {
    $archivo = $this->backups->hacer(Backups::MANUAL);
    $admin = User::factory()->adminDeCentro()->create();

    $this->actingAs($admin)->get(route('admin.backups'))->assertNotFound();
    $this->actingAs($admin)->get(route('admin.backups.show', $archivo))->assertNotFound();
    $this->actingAs($admin)->post(route('admin.backups.store'))->assertNotFound();

    $this->actingAs($this->su)->get('/admin/backups/..%2F..%2F.env/descargar')->assertNotFound();
    $this->actingAs($this->su)->get('/admin/backups/backup-20261201-000000.json')->assertNotFound();
});

test('el comando y el scheduler', function () {
    $this->artisan('puya:backup')->assertSuccessful();
    expect($this->backups->listar())->toHaveCount(1);

    $this->artisan('schedule:list')->expectsOutputToContain('backups')->assertSuccessful();
});
