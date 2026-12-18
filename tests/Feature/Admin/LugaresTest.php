<?php

use App\Lugares\Habilitar;
use App\Models\Album;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
});

test('las pantallas de lugares son sólo para admins (404)', function () {
    $lugar = Lugar::factory()->create();
    $editor = User::factory()->editor()->create();

    $this->actingAs($editor)->get(route('admin.lugares'))->assertNotFound();
    $this->actingAs($editor)->get(route('admin.lugares.show', $lugar))->assertNotFound();
    $this->actingAs($editor)->post(route('admin.lugares.store'), ['nombre' => 'X', 'tipo' => 'centro'])->assertNotFound();
    $this->actingAs($editor)->put(route('admin.lugares.habilitar', [$lugar, 'albums']), ['ids' => []])->assertNotFound();
});

test('crear, renombrar y borrar un lugar', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.lugares.store'), ['nombre' => '  Centro Palermo ', 'tipo' => 'centro'])
        ->assertRedirect(route('admin.lugares.show', Lugar::sole()));

    $lugar = Lugar::sole();
    expect($lugar->nombre)->toBe('Centro Palermo')->and($lugar->tipo)->toBe(Lugar::TIPO_CENTRO);

    // Sin nombres repetidos, y el tipo es Centro o Anexo.
    $this->actingAs($this->admin)->post(route('admin.lugares.store'), ['nombre' => 'Centro Palermo', 'tipo' => 'centro'])
        ->assertSessionHasErrors('nombre');
    $this->actingAs($this->admin)->post(route('admin.lugares.store'), ['nombre' => 'Otro', 'tipo' => 'sede'])
        ->assertSessionHasErrors('tipo');

    $this->actingAs($this->admin)->patch(route('admin.lugares.update', $lugar), ['nombre' => 'Anexo Palermo', 'tipo' => 'anexo'])
        ->assertRedirect();
    expect($lugar->fresh())->nombre->toBe('Anexo Palermo')->tipo->toBe(Lugar::TIPO_ANEXO);

    $this->actingAs($this->admin)->delete(route('admin.lugares.destroy', $lugar))->assertRedirect(route('admin.lugares'));
    expect(Lugar::count())->toBe(0);
});

test('la lista cuenta personas, álbumes, playlists y scripts de cada lugar', function () {
    $lugar = Lugar::factory()->create(['nombre' => 'Centro Uno']);
    $lugar->users()->attach(User::factory()->count(2)->create());
    $lugar->albums()->attach(Album::factory()->count(3)->create());

    $this->actingAs($this->admin)->get(route('admin.lugares'))
        ->assertInertia(fn ($p) => $p
            ->component('admin/Lugares')
            ->where('lugares.0.nombre', 'Centro Uno')
            ->where('lugares.0.personas', 2)
            ->where('lugares.0.albums', 3)
            ->where('lugares.0.playlists', 0));
});

test('el detalle trae todo para tildar y lo que ya está', function () {
    $lugar = Lugar::factory()->create();
    [$uno] = Album::factory()->count(2)->create();
    $lugar->albums()->attach($uno);

    $this->actingAs($this->admin)->get(route('admin.lugares.show', $lugar))
        ->assertInertia(fn ($p) => $p
            ->component('admin/Lugar')
            ->has('opciones.albums', 2)
            ->where('elegidos.albums', [$uno->id])
            ->has('opciones.personas', 1));
});

test('guardar una pestaña deja exactamente lo tildado', function () {
    $lugar = Lugar::factory()->create();
    [$a, $b, $c] = Album::factory()->count(3)->create();
    $lugar->albums()->attach([$a->id, $b->id]);
    $ana = User::factory()->create();

    $this->actingAs($this->admin)->put(route('admin.lugares.habilitar', [$lugar, 'albums']), ['ids' => [$b->id, $c->id]])
        ->assertRedirect();
    $this->actingAs($this->admin)->put(route('admin.lugares.habilitar', [$lugar, 'personas']), ['ids' => [$ana->id]])
        ->assertRedirect();

    expect($lugar->albums()->pluck('albums.id')->sort()->values()->all())->toBe([$b->id, $c->id])
        ->and($ana->idsDeLugares())->toBe([$lugar->id]);

    // Ana ahora ve esos dos álbumes, y no el primero.
    $this->actingAs($ana)->get(route('albums.show', $c))->assertOk();
    $this->actingAs($ana)->get(route('albums.show', $a))->assertNotFound();
});

test('habilitar playlists desde el lugar suma sus álbumes', function () {
    $lugar = Lugar::factory()->create();
    $album = Album::factory()->create();
    $pista = Pista::factory()->for($album)->create();
    $playlist = Playlist::factory()->create();
    $playlist->agregar([$pista->id]);

    $this->actingAs($this->admin)
        ->put(route('admin.lugares.habilitar', [$lugar, 'playlists']), ['ids' => [$playlist->id]])
        ->assertSessionHas('inertia.flash_data.toast.message', 'Guardado. También se habilitó 1 álbum de sus temas.');

    expect($lugar->albums()->pluck('albums.id')->all())->toBe([$album->id]);

    // Sacarla no saca el álbum: puede estar por otro motivo.
    $this->actingAs($this->admin)->put(route('admin.lugares.habilitar', [$lugar, 'playlists']), ['ids' => []]);
    expect($lugar->playlists()->count())->toBe(0)
        ->and($lugar->albums()->count())->toBe(1);
});

test('desde la playlist: habilitar, y después completar los álbumes de temas que se sumaron', function () {
    $lugar = Lugar::factory()->create();
    $primero = Pista::factory()->for(Album::factory())->create();
    $playlist = Playlist::factory()->create();
    $playlist->agregar([$primero->id]);

    $this->actingAs($this->admin)->put(route('playlists.lugares', $playlist), ['lugares' => [$lugar->id]])
        ->assertSessionHas('inertia.flash_data.toast.message', 'La playlist se ve en 1 lugar. También se habilitó 1 álbum de sus temas.');

    // Alguien que no es admin le suma un tema de otro álbum: ése no se habilita solo.
    $segundo = Pista::factory()->for(Album::factory())->create();
    $playlist->agregar([$segundo->id]);

    $this->actingAs($this->admin)->get(route('playlists.show', $playlist))
        ->assertInertia(fn ($p) => $p
            ->where('lugares.puedeHabilitar', true)
            ->where('lugares.elegidos', [$lugar->id])
            ->where('lugares.faltantes', 1));

    $this->actingAs($this->admin)->post(route('playlists.lugares.completar', $playlist))->assertRedirect();

    expect($segundo->album->lugares()->pluck('lugares.id')->all())->toBe([$lugar->id]);
});

test('lo que sumó un editor no se habilita solo con un guardado de rutina del admin', function () {
    // Una playlist que se ve en el lugar B, y un editor de otro lugar que le
    // suma un tema de un álbum que en B no está.
    $b = Lugar::factory()->create();
    $deB = Pista::factory()->for(Album::factory())->create();
    $playlist = Playlist::factory()->create();
    $playlist->agregar([$deB->id]);
    $this->actingAs($this->admin)->put(route('playlists.lugares', $playlist), ['lugares' => [$b->id]]);

    $ajeno = Pista::factory()->for(Album::factory())->create();
    $playlist->agregar([$ajeno->id]);
    $enB = fn () => $ajeno->album->lugares()->where('lugares.id', $b->id)->exists();

    // 1) El admin agrega otro tema: se habilita el álbum de ESE tema, no el ajeno.
    $otro = Pista::factory()->for(Album::factory())->create();
    $this->actingAs($this->admin)->post(route('playlists.agregar', $playlist), ['pistas' => [$otro->id]]);
    expect($otro->album->lugares()->where('lugares.id', $b->id)->exists())->toBeTrue()
        ->and($enB())->toBeFalse();

    // 2) Vuelve a guardar «¿Dónde se ve?» sin cambiar nada.
    $this->actingAs($this->admin)->put(route('playlists.lugares', $playlist), ['lugares' => [$b->id]]);
    expect($enB())->toBeFalse();

    // 3) Guarda la pestaña de playlists del lugar B, con la misma tildada.
    $this->actingAs($this->admin)->put(route('admin.lugares.habilitar', [$b, 'playlists']), ['ids' => [$playlist->id]]);
    expect($enB())->toBeFalse();

    // Sigue a la vista como faltante, y el admin lo completa si quiere.
    expect(app(Habilitar::class)->faltantes($playlist))->toBe(1);
    $this->actingAs($this->admin)->post(route('playlists.lugares.completar', $playlist));
    expect($enB())->toBeTrue();
});

test('una playlist nueva en otro lugar sí lleva todos sus álbumes', function () {
    [$b, $c] = Lugar::factory()->count(2)->create();
    $pista = Pista::factory()->for(Album::factory())->create();
    $playlist = Playlist::factory()->create();
    $playlist->agregar([$pista->id]);
    $playlist->lugares()->attach($b);

    $this->actingAs($this->admin)->put(route('playlists.lugares', $playlist), ['lugares' => [$b->id, $c->id]]);

    expect($pista->album->lugares()->pluck('lugares.id')->all())->toBe([$c->id]);
});

test('desde el álbum: el admin elige sus lugares', function () {
    $album = Album::factory()->create();
    [$uno, $dos] = Lugar::factory()->count(2)->create();

    $this->actingAs($this->admin)->get(route('albums.show', $album))
        ->assertInertia(fn ($p) => $p->has('lugares.todos', 2)->where('lugares.elegidos', []));

    $this->actingAs($this->admin)->put(route('albums.lugares', $album), ['lugares' => [$uno->id, $dos->id]])
        ->assertSessionHas('inertia.flash_data.toast.message', 'El álbum se ve en 2 lugares.');

    $this->actingAs($this->admin)->put(route('albums.lugares', $album), ['lugares' => []])
        ->assertSessionHas('inertia.flash_data.toast.message', 'El álbum ya no se ve en ningún lugar.');

    expect($album->lugares()->count())->toBe(0);
});

test('borrar un lugar limpia lo habilitado, pero no borra nada del contenido', function () {
    $lugar = Lugar::factory()->create();
    $album = Album::factory()->create();
    $playlist = Playlist::factory()->create();
    $script = Script::factory()->create();
    $ana = User::factory()->create();
    $lugar->albums()->attach($album);
    $lugar->playlists()->attach($playlist);
    $lugar->scripts()->attach($script);
    $lugar->users()->attach($ana);

    $this->actingAs($this->admin)->delete(route('admin.lugares.destroy', $lugar));

    expect(DB::table('album_lugar')->count())->toBe(0)
        ->and(DB::table('lugar_playlist')->count())->toBe(0)
        ->and(DB::table('lugar_script')->count())->toBe(0)
        ->and(DB::table('lugar_user')->where('lugar_id', $lugar->id)->count())->toBe(0)
        ->and($album->exists && Album::query()->whereKey($album->id)->exists())->toBeTrue()
        ->and(Playlist::query()->whereKey($playlist->id)->exists())->toBeTrue()
        ->and(Script::query()->whereKey($script->id)->exists())->toBeTrue()
        ->and(User::query()->whereKey($ana->id)->exists())->toBeTrue();
});
