<?php

use App\Models\Actividad;
use App\Models\Album;
use App\Models\Escucha;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\User;
use App\Models\Visita;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Las estadísticas de uso: lo que se registra (escuchas, visitas, el lugar de
 * cada cambio) y la página que lo muestra al superadmin.
 */

beforeEach(function () {
    $this->ana = User::factory()->create(['name' => 'Ana']);
    $this->beto = User::factory()->create(['name' => 'Beto']);
    $this->admin = User::factory()->admin()->create(['name' => 'Super']);
    $this->album = Album::factory()->create(['titulo' => 'Cantos']);
    $this->pista = Pista::factory()->for($this->album)->create(['titulo' => 'Om', 'duracion_seg' => 300]);
    $this->lugar = enLugar($this->ana, $this->beto, $this->album);
});

function escuchar(User $quien, Pista $pista, int $segundos, ?string $clave = null, ?int $playlist = null): string
{
    $clave ??= (string) Str::uuid();

    test()->actingAs($quien)
        ->postJson(route('escuchas.store'), ['clave' => $clave, 'pista' => $pista->id, 'playlist' => $playlist, 'segundos' => $segundos])
        ->assertNoContent();

    return $clave;
}

/* ---------- Lo que se registra ---------- */

test('una escucha se crea con su lugar y su playlist, y los avisos siguientes la actualizan', function () {
    $playlist = Playlist::factory()->for($this->ana)->create();

    $clave = escuchar($this->ana, $this->pista, 30, playlist: $playlist->id);
    escuchar($this->ana, $this->pista, 95, $clave);
    // Un aviso viejo que llega tarde no la baja.
    escuchar($this->ana, $this->pista, 60, $clave);

    $escucha = Escucha::sole();
    expect($escucha->segundos)->toBe(95)
        ->and($escucha->user_id)->toBe($this->ana->id)
        ->and($escucha->lugar_id)->toBe($this->lugar->id)
        ->and($escucha->album_id)->toBe($this->album->id)
        ->and($escucha->playlist_id)->toBe($playlist->id);
});

test('una escucha no pasa de lo que dura el tema (más un margen)', function () {
    escuchar($this->ana, $this->pista, 5000);

    expect(Escucha::sole()->segundos)->toBe(360);
});

test('la escucha de otra persona no se toca con su clave', function () {
    $clave = escuchar($this->ana, $this->pista, 40);
    escuchar($this->beto, $this->pista, 200, $clave);

    expect(Escucha::sole()->segundos)->toBe(40);
});

test('entrar anota la visita del día, una sola vez, con el lugar', function () {
    $this->actingAs($this->ana)->get(route('inicio'))->assertOk();
    $this->actingAs($this->ana)->get(route('albums.show', $this->album))->assertOk();

    $visita = Visita::sole();
    expect($visita->user_id)->toBe($this->ana->id)
        ->and($visita->lugar_id)->toBe($this->lugar->id)
        ->and($visita->fecha->toDateString())->toBe(now(Visita::ZONA)->toDateString());
});

test('al otro día es otra visita, y la última hora se mueve', function () {
    $this->actingAs($this->ana)->get(route('inicio'));
    $this->travel(15)->minutes();
    $this->actingAs($this->ana)->get(route('inicio'));

    expect(Visita::sole()->ultima->greaterThan(Visita::sole()->primera))->toBeTrue();

    $this->travel(1)->days();
    $this->actingAs($this->ana)->get(route('inicio'));

    expect(Visita::query()->count())->toBe(2);
});

test('un pendiente no deja visitas', function () {
    $pendiente = User::factory()->pendiente()->create();

    $this->actingAs($pendiente)->get(route('inicio'));

    expect(Visita::query()->count())->toBe(0);
});

test('cada cambio guarda desde qué lugar se hizo', function () {
    $this->actingAs($this->ana)->post(route('carpetas.store'), ['nombre' => 'Retiro']);
    $this->actingAs($this->admin)->post(route('carpetas.store'), ['nombre' => 'Del super']);

    expect(Actividad::query()->orderBy('id')->pluck('lugar_id')->all())->toBe([$this->lugar->id, null]);
});

/* ---------- La página ---------- */

test('las estadísticas las ve solo el superadmin', function () {
    $adminDeCentro = User::factory()->adminDeCentro()->create();

    $this->actingAs($adminDeCentro)->get(route('admin.estadisticas'))->assertNotFound();
    $this->actingAs($this->ana)->get(route('admin.estadisticas'))->assertNotFound();
    $this->actingAs($this->admin)->get(route('admin.estadisticas'))->assertOk();
});

test('totales, por lugar, por persona y lo más escuchado', function () {
    $playlist = Playlist::factory()->for($this->ana)->create(['nombre' => 'Mañana']);
    escuchar($this->ana, $this->pista, 120, playlist: $playlist->id);
    escuchar($this->ana, $this->pista, 200);
    // Salteado enseguida: suma tiempo, no es una reproducción.
    escuchar($this->beto, $this->pista, 10);
    $this->actingAs($this->ana)->get(route('inicio'));
    $this->actingAs($this->ana)->post(route('carpetas.store'), ['nombre' => 'Retiro']);

    $this->actingAs($this->admin)->get(route('admin.estadisticas'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Estadisticas')
            // Ana entró; el superadmin también (al abrir la página).
            ->where('totales.personas', 2)
            ->where('totales.segundos', 330)
            ->where('totales.reproducciones', 2)
            ->where('totales.cambios', 1)
            ->where('porLugar.0.nombre', 'Lugar de prueba')
            ->where('porLugar.0.miembros', 2)
            ->where('porLugar.0.activas', 1)
            ->where('porLugar.0.segundos', 330)
            ->where('porLugar.0.cambios', 1)
            ->where('porLugar.1.nombre', 'Sin lugar (superadmin)')
            ->where('porPersona.0.name', 'Ana')
            ->where('porPersona.0.segundos', 320)
            ->where('porPersona.0.reproducciones', 2)
            ->where('porPersona.0.dias', 1)
            ->where('porPersona.0.cambios', 1)
            ->where('porPersona.1.name', 'Beto')
            ->where('porPersona.1.reproducciones', 0)
            ->where('porPersona.1.ultimo', fn ($v) => $v !== null)
            ->where('temas.0.nombre', 'Om')
            ->where('temas.0.reproducciones', 2)
            ->where('temas.0.personas', 2)
            ->where('albums.0.nombre', 'Cantos')
            ->where('playlists.0.nombre', 'Mañana')
            ->where('playlists.0.segundos', 120));
});

test('el período deja afuera lo viejo, y se filtra por lugar y por persona', function () {
    escuchar($this->ana, $this->pista, 100);
    $this->travel(40)->days();
    escuchar($this->beto, $this->pista, 50);

    $this->actingAs($this->admin)->get(route('admin.estadisticas', ['dias' => 30]))
        ->assertInertia(fn (Assert $page) => $page->where('totales.segundos', 50));

    $this->actingAs($this->admin)->get(route('admin.estadisticas', ['dias' => 0]))
        ->assertInertia(fn (Assert $page) => $page->where('totales.segundos', 150));

    $this->actingAs($this->admin)->get(route('admin.estadisticas', ['dias' => 0, 'usuario' => $this->ana->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('totales.segundos', 100)
            ->has('porPersona', 1));

    $this->actingAs($this->admin)->get(route('admin.estadisticas', ['dias' => 0, 'lugar' => 'ninguno']))
        ->assertInertia(fn (Assert $page) => $page->where('totales.segundos', 0));
});
