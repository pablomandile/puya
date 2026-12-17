<?php

use App\Models\Album;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\ScriptLinea;
use App\Models\User;

beforeEach(function () {
    $this->editor = User::factory()->editor()->create(['name' => 'Eva Editora']);
    $this->admin = User::factory()->admin()->create();
    $this->usuario = User::factory()->create();

    $album = Album::factory()->create(['titulo' => 'Cantos', 'interprete' => 'Coro de Tarpa']);
    $this->pistas = Pista::factory()->count(3)->for($album)->sequence(
        ['titulo' => 'Zamba del amanecer', 'interprete' => null, 'duracion_seg' => 200],
        ['titulo' => 'Chacarera', 'interprete' => 'Ana', 'duracion_seg' => 165],
        ['titulo' => 'Vidala', 'interprete' => null, 'duracion_seg' => 250],
    )->create();

    $this->viaje = Playlist::factory()->for($this->usuario)->create(['nombre' => 'Para el viaje']);
    $this->viaje->agregar([$this->pistas[0]->id, $this->pistas[1]->id]);

    $this->cierre = Playlist::factory()->for($this->usuario)->create(['nombre' => 'El cierre']);
    $this->cierre->agregar([$this->pistas[2]->id]);
});

function scriptDe(User $quien, string $nombre = 'Ceremonia de mayo'): Script
{
    test()->actingAs($quien)->post(route('scripts.store'), ['nombre' => $nombre])->assertRedirect();

    return Script::query()->where('nombre', $nombre)->sole();
}

/* ---------- Permisos ---------- */

test('un editor y un admin crean scripts; un usuario común no', function () {
    scriptDe($this->editor, 'Del editor');
    scriptDe($this->admin, 'Del admin');

    $this->actingAs($this->usuario)->post(route('scripts.store'), ['nombre' => 'X'])->assertForbidden();

    expect(Script::count())->toBe(2);
});

test('todos ven el script y bajan el PDF y el texto, pero sólo los editores lo cambian', function () {
    $script = scriptDe($this->editor);
    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->viaje->id]);
    $linea = ScriptLinea::query()->first();

    $this->actingAs($this->usuario)->get(route('scripts.show', $script))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('scripts/Show')->where('script.editable', false));
    $this->actingAs($this->usuario)->get(route('scripts.pdf', $script))->assertOk();
    $this->actingAs($this->usuario)->get(route('scripts.texto', $script))->assertOk();

    $this->actingAs($this->usuario)->patch(route('scripts.update', $script), ['nombre' => 'Mío'])->assertForbidden();
    $this->actingAs($this->usuario)->patchJson(route('scripts.comentar', [$script, $linea]), ['comentario' => 'x'])->assertForbidden();
    $this->actingAs($this->usuario)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->cierre->id])->assertForbidden();
    $this->actingAs($this->usuario)->delete(route('scripts.destroy', $script))->assertForbidden();

    // Otro editor (y un admin) sí: cualquier editor, cualquier script.
    $otroEditor = User::factory()->editor()->create();
    $this->actingAs($otroEditor)->patch(route('scripts.update', $script), ['nombre' => 'Renombrado'])->assertRedirect();
    expect($script->fresh()->nombre)->toBe('Renombrado');
});

test('un pendiente no entra', function () {
    $script = scriptDe($this->editor);

    $this->actingAs(User::factory()->pendiente()->create())
        ->get(route('scripts.show', $script))
        ->assertRedirect(route('espera'));
});

test('la barra lateral recibe los scripts y si quien mira es editor', function () {
    scriptDe($this->editor, 'Bbb');
    scriptDe($this->editor, 'Aaa');

    $this->actingAs($this->usuario)->get(route('inicio'))
        ->assertInertia(fn ($p) => $p
            ->where('scripts.0.nombre', 'Aaa')
            ->has('scripts', 2)
            ->where('auth.user.esEditor', false));

    $this->actingAs($this->editor)->get(route('inicio'))
        ->assertInertia(fn ($p) => $p->where('auth.user.esEditor', true));
});

/* ---------- Copiar playlists ---------- */

test('cada playlist entra como un bloque con su título, la segunda al final', function () {
    $script = scriptDe($this->editor);

    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->viaje->id])->assertRedirect();
    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->cierre->id])->assertRedirect();

    $this->actingAs($this->editor)->get(route('scripts.show', $script))
        ->assertInertia(fn ($p) => $p
            ->has('bloques', 2)
            ->where('bloques.0.titulo', 'Para el viaje')
            ->where('bloques.0.duracion', 365)
            ->where('bloques.0.lineas.0.numero', 1)
            ->where('bloques.0.lineas.0.titulo', 'Zamba del amanecer')
            // Sin intérprete propio, el del álbum.
            ->where('bloques.0.lineas.0.interprete', 'Coro de Tarpa')
            ->where('bloques.0.lineas.1.numero', 2)
            ->where('bloques.0.lineas.1.interprete', 'Ana')
            ->where('bloques.1.titulo', 'El cierre')
            // La numeración vuelve a empezar en cada bloque.
            ->where('bloques.1.lineas.0.numero', 1)
            ->where('script.duracionTotal', 615)
            ->where('script.temas', 3));
});

test('«Armar script» desde una playlist: nace con su nombre y su contenido', function () {
    $res = $this->actingAs($this->editor)->post(route('scripts.store'), ['playlist_id' => $this->viaje->id]);

    $script = Script::sole();
    $res->assertRedirect(route('scripts.show', $script));

    expect($script->nombre)->toBe('Para el viaje')
        ->and($script->bloques)->toHaveCount(1)
        ->and($script->bloques[0]->titulo)->toBe('Para el viaje')
        ->and($script->bloques[0]->lineas->pluck('titulo')->all())->toBe(['Zamba del amanecer', 'Chacarera']);

    $this->actingAs($this->usuario)->post(route('scripts.store'), ['playlist_id' => $this->viaje->id])->assertForbidden();
});

test('es una copia fija: lo que pase después con la playlist o el catálogo no lo cambia', function () {
    $script = scriptDe($this->editor);
    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->viaje->id]);

    // La playlist cambia y después se borra; un tema se borra del catálogo.
    $this->viaje->agregar([$this->pistas[2]->id]);
    $this->viaje->update(['nombre' => 'Otro nombre']);
    $this->pistas[0]->delete();
    $this->viaje->delete();

    $bloque = $script->bloques()->with('lineas')->sole();

    expect($bloque->titulo)->toBe('Para el viaje')
        ->and($bloque->playlist_id)->toBeNull()
        ->and($bloque->lineas->pluck('titulo')->all())->toBe(['Zamba del amanecer', 'Chacarera'])
        ->and($bloque->lineas[0]->pista_id)->toBeNull()
        ->and($bloque->lineas[1]->pista_id)->toBe($this->pistas[1]->id);
});

test('quitar un bloque deja los demás', function () {
    $script = scriptDe($this->editor);
    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->viaje->id]);
    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->cierre->id]);

    $this->actingAs($this->editor)->delete(route('scripts.quitarBloque', [$script, $script->bloques()->first()]))->assertRedirect();

    expect($script->bloques()->pluck('titulo')->all())->toBe(['El cierre'])
        ->and(ScriptLinea::count())->toBe(1);
});

/* ---------- Comentarios y notas ---------- */

test('el comentario es por tema, y una línea de otro script da 404', function () {
    $script = scriptDe($this->editor);
    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->viaje->id]);
    $linea = $script->lineas()->orderBy('script_lineas.id')->first();

    $this->actingAs($this->editor)
        ->patchJson(route('scripts.comentar', [$script, $linea]), ['comentario' => 'Entra el coro desde el fondo'])
        ->assertOk();
    expect($linea->fresh()->comentario)->toBe('Entra el coro desde el fondo');

    // Vaciarlo lo deja en null.
    $this->actingAs($this->editor)->patchJson(route('scripts.comentar', [$script, $linea]), ['comentario' => ''])->assertOk();
    expect($linea->fresh()->comentario)->toBeNull();

    $otro = scriptDe($this->editor, 'Otro');
    $this->actingAs($this->editor)->patchJson(route('scripts.comentar', [$otro, $linea]), ['comentario' => 'x'])->assertNotFound();
});

test('las notas se guardan solas (JSON) y renombrar redirige', function () {
    $script = scriptDe($this->editor);

    $this->actingAs($this->editor)
        ->patchJson(route('scripts.update', $script), ['notas_inicio' => 'Luces bajas', 'notas_fin' => 'Gracias'])
        ->assertOk()
        ->assertJson(['guardado' => true]);

    expect($script->fresh())->notas_inicio->toBe('Luces bajas')->notas_fin->toBe('Gracias');
});

/* ---------- Exportar ---------- */

test('el PDF sale como PDF, con el nombre del script', function () {
    $script = scriptDe($this->editor, 'Ceremonia: mayo');
    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->viaje->id]);

    $res = $this->actingAs($this->usuario)->get(route('scripts.pdf', $script));

    $res->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($res->headers->get('Content-Disposition'))->toContain('Script - Ceremonia- mayo.pdf')
        ->and(substr((string) $res->getContent(), 0, 4))->toBe('%PDF');
});

test('el texto trae los bloques, los temas numerados con su duración y los comentarios', function () {
    $script = scriptDe($this->editor);
    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->viaje->id]);
    $this->actingAs($this->editor)->post(route('scripts.agregarPlaylist', $script), ['playlist_id' => $this->cierre->id]);
    $linea = $script->lineas()->orderBy('script_lineas.id')->first();
    $this->actingAs($this->editor)->patchJson(route('scripts.comentar', [$script, $linea]), ['comentario' => 'Luces bajas']);

    $texto = $this->actingAs($this->usuario)->get(route('scripts.texto', $script))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
        ->getContent();

    expect($texto)
        ->toContain('CEREMONIA DE MAYO')
        ->toContain('== Para el viaje (2 temas · 6:05) ==')
        ->toContain('  1. Zamba del amanecer — Coro de Tarpa · Cantos  [3:20]')
        ->toContain('      > Luces bajas')
        ->toContain('== El cierre (1 tema · 4:10) ==');
});

/* ---------- El rol Editor ---------- */

test('un editor edita la playlist de otro, pero no entra a lo de admin', function () {
    $this->actingAs($this->editor)
        ->patch(route('playlists.update', $this->viaje), ['nombre' => 'Viaje largo'])
        ->assertRedirect();
    expect($this->viaje->fresh()->nombre)->toBe('Viaje largo');

    $this->actingAs($this->editor)->get(route('admin.usuarios'))->assertNotFound();
    $this->actingAs($this->editor)->get(route('admin.subir'))->assertNotFound();
});

test('un admin hace editor a alguien, y el último admin no puede dejar de serlo', function () {
    $this->actingAs($this->admin)
        ->patch(route('admin.usuarios.rol', $this->usuario), ['rol' => 'editor'])
        ->assertRedirect();
    expect($this->usuario->fresh()->esEditor())->toBeTrue()
        ->and($this->usuario->fresh()->esAdmin())->toBeFalse();

    $this->actingAs($this->admin)
        ->patch(route('admin.usuarios.rol', $this->admin), ['rol' => 'editor'])
        ->assertRedirect();
    expect($this->admin->fresh()->esAdmin())->toBeTrue();
});

/* ---------- Pausas ---------- */

test('las pausas se copian al script: sin número, pero suman al subtotal', function () {
    $this->viaje->agregarPausa(30, $this->viaje->items()->first());

    $this->actingAs($this->editor)->post(route('scripts.store'), ['playlist_id' => $this->viaje->id]);
    $script = Script::sole();

    $pausa = $script->lineas()->where('es_pausa', true)->sole();
    expect($pausa->pista_id)->toBeNull()
        ->and($pausa->duracion_seg)->toBe(30);

    $this->actingAs($this->usuario)
        ->get(route('scripts.show', $script))
        ->assertInertia(fn ($p) => $p
            ->where('bloques.0.lineas.0.numero', 1)
            ->where('bloques.0.lineas.1.esPausa', true)
            ->where('bloques.0.lineas.1.numero', null)
            ->where('bloques.0.lineas.2.numero', 2)
            ->where('bloques.0.temas', 2)
            ->where('bloques.0.duracion', 200 + 30 + 165)
            ->where('script.temas', 2));

    $texto = $this->actingAs($this->usuario)->get(route('scripts.texto', $script))->getContent();
    expect($texto)
        ->toContain('== Para el viaje (2 temas · 6:35) ==')
        ->toContain('  1. Zamba del amanecer')
        ->toContain('— Pausa 0:30 —')
        ->toContain('  2. Chacarera');

    $html = view('pdf.script', ['script' => $script->load('user', 'bloques.lineas'), 'logo' => ''])->render();
    expect($html)->toContain('— Pausa 0:30 —')->toContain('2 temas');

    $this->actingAs($this->usuario)->get(route('scripts.pdf', $script))->assertOk();
});

test('la nota de una pausa queda como su comentario en el script', function () {
    $this->viaje->agregarPausa(30, $this->viaje->items()->first(), 'Tiempo para acomodar el micrófono');

    $this->actingAs($this->editor)->post(route('scripts.store'), ['playlist_id' => $this->viaje->id]);
    $script = Script::sole();

    expect($script->lineas()->where('es_pausa', true)->sole()->comentario)->toBe('Tiempo para acomodar el micrófono')
        ->and($script->lineas()->where('es_pausa', false)->pluck('comentario')->filter()->all())->toBe([]);

    $texto = $this->actingAs($this->usuario)->get(route('scripts.texto', $script))->getContent();
    expect($texto)->toContain("— Pausa 0:30 —\n      > Tiempo para acomodar el micrófono");

    $html = view('pdf.script', ['script' => $script->load('user', 'bloques.lineas'), 'logo' => ''])->render();
    expect($html)->toContain('Tiempo para acomodar el micrófono');
});
