<?php

use App\Http\Middleware\LugarActual;
use App\Models\Album;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\User;
use App\Notifications\CuentaEnEspera;
use App\Usuarios\AvisarCuentaEnEspera;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Mp3DePrueba;

/*
 * El rol es de cada lugar: al entrar la persona dice dónde está y toma el rol
 * de ahí. En un Anexo, siempre coordinador. El superadmin ve y maneja todo.
 */

beforeEach(function () {
    $this->centro = Lugar::factory()->create(['nombre' => 'Centro Palermo']);
    $this->otroCentro = Lugar::factory()->create(['nombre' => 'Centro Belgrano']);
    $this->anexo = Lugar::factory()->anexo()->create(['nombre' => 'Anexo Tigre']);

    // Admin en Palermo y, además, va al Anexo.
    $this->ana = User::factory()->create(['name' => 'Ana']);
    $this->ana->lugares()->attach([
        $this->centro->id => ['rol' => User::ROL_ADMIN],
        $this->anexo->id => ['rol' => User::ROL_COORDINADOR],
    ]);
});

/** Pide como $usuario, parado en $lugar. */
function estandoEn(User $usuario, Lugar $lugar): mixed
{
    return test()->actingAs($usuario)->withSession([LugarActual::SESION => $lugar->id]);
}

/* ---------- El lugar actual ---------- */

test('con varios lugares, al entrar pregunta dónde está', function () {
    $this->actingAs($this->ana)
        ->get(route('inicio'), ['Accept' => 'text/html'])
        ->assertRedirect(route('lugar.elegir'));

    $this->actingAs($this->ana)->get(route('lugar.elegir'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('LugarActual')
            ->has('lugares', 2)
            ->where('lugares.0.nombre', 'Centro Palermo')
            ->where('lugares.0.rol', 'admin')
            ->where('lugares.1.rol', 'coordinador'));

    $this->actingAs($this->ana)
        ->put(route('lugar.establecer'), ['lugar' => $this->centro->id])
        ->assertRedirect(route('inicio'))
        ->assertSessionHas(LugarActual::SESION, $this->centro->id);
});

test('con un solo lugar entra directo a ese', function () {
    $beto = User::factory()->create();
    $beto->lugares()->attach($this->otroCentro);

    $this->actingAs($beto)
        ->get(route('inicio'), ['Accept' => 'text/html'])
        ->assertOk()
        ->assertInertia(fn ($p) => $p->where('auth.user.lugarActual.nombre', 'Centro Belgrano'));
});

test('no puede decir que está en un lugar que no es suyo', function () {
    $this->actingAs($this->ana)
        ->put(route('lugar.establecer'), ['lugar' => $this->otroCentro->id])
        ->assertStatus(422);

    // Ni metiéndolo en la sesión: no cuenta, y vuelve a preguntar.
    estandoEn($this->ana, $this->otroCentro)
        ->get(route('inicio'))
        ->assertRedirect(route('lugar.elegir'));

    // Un pedido que no es una página (el audio, un fetch) sigue, sin lugar.
    estandoEn($this->ana, $this->otroCentro)
        ->getJson(route('pistas.estado', Pista::factory()->create()))
        ->assertNotFound();
});

test('admin en su Centro; en el Anexo, coordinador', function () {
    estandoEn($this->ana, $this->centro)->get(route('inicio'))
        ->assertInertia(fn ($p) => $p
            ->where('auth.user.rol', 'admin')
            ->where('auth.user.esAdmin', true)
            ->where('auth.user.esSuperadmin', false)
            ->where('auth.user.variosLugares', true));

    estandoEn($this->ana, $this->anexo)->get(route('inicio'))
        ->assertInertia(fn ($p) => $p
            ->where('auth.user.rol', 'coordinador')
            ->where('auth.user.esAdmin', false)
            ->where('auth.user.esEditor', false));

    estandoEn($this->ana, $this->anexo)->get(route('admin.usuarios'))->assertNotFound();
});

test('un rol de admin guardado en un Anexo no vale', function () {
    $this->ana->lugares()->updateExistingPivot($this->anexo->id, ['rol' => User::ROL_ADMIN]);

    estandoEn($this->ana, $this->anexo)->get(route('admin.usuarios'))->assertNotFound();
});

test('ve sólo lo del lugar donde está, más lo suyo; el superadmin, todo', function () {
    $dePalermo = Album::factory()->create(['titulo' => 'De Palermo']);
    $delAnexo = Album::factory()->create(['titulo' => 'Del Anexo']);
    $dePalermo->lugares()->attach($this->centro);
    $delAnexo->lugares()->attach($this->anexo);

    estandoEn($this->ana, $this->centro)->get(route('inicio'))
        ->assertInertia(fn ($p) => $p->has('albums', 1)->where('albums.0.titulo', 'De Palermo'));
    estandoEn($this->ana, $this->anexo)->get(route('inicio'))
        ->assertInertia(fn ($p) => $p->has('albums', 1)->where('albums.0.titulo', 'Del Anexo'));

    // El superadmin ve todo, esté donde esté (o en ningún lado).
    $jefa = User::factory()->admin()->create();
    $jefa->lugares()->attach([$this->centro->id, $this->anexo->id]);
    $this->actingAs($jefa)->get(route('inicio'), ['Accept' => 'text/html'])
        ->assertOk()
        ->assertInertia(fn ($p) => $p->has('albums', 2));
});

test('si le sacan el lugar donde está, deja de verlo', function () {
    $album = Album::factory()->create();
    $album->lugares()->attach($this->centro);

    estandoEn($this->ana, $this->centro)->get(route('albums.show', $album))->assertOk();

    $this->ana->lugares()->detach($this->centro);

    estandoEn($this->ana, $this->centro)->get(route('albums.show', $album))->assertNotFound();
});

/* ---------- El admin de un Centro ---------- */

test('el admin de un Centro ve y maneja sólo su Centro', function () {
    $beto = User::factory()->create(['name' => 'Beto']);
    $beto->lugares()->attach($this->centro);
    $carla = User::factory()->create(['name' => 'Carla']);
    $carla->lugares()->attach($this->otroCentro);

    estandoEn($this->ana, $this->centro)->get(route('admin.usuarios'))
        ->assertInertia(fn ($p) => $p
            ->where('esSuperadmin', false)
            ->has('lugares', 1)
            ->where('lugares.0.nombre', 'Centro Palermo')
            ->has('usuarios', 2)
            ->where('usuarios.0.name', 'Ana')
            ->where('usuarios.1.name', 'Beto')
            // De Ana sólo se ve su rol en Palermo, no el Anexo.
            ->where('usuarios.0.lugares', [['id' => $this->centro->id, 'rol' => 'admin']]));

    estandoEn($this->ana, $this->centro)->get(route('admin.lugares'))
        ->assertRedirect(route('admin.lugares.show', $this->centro));
    estandoEn($this->ana, $this->centro)->get(route('admin.lugares.show', $this->centro))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->where('puedeEditarlo', false));
    estandoEn($this->ana, $this->centro)->get(route('admin.lugares.show', $this->otroCentro))->assertNotFound();
    estandoEn($this->ana, $this->centro)
        ->put(route('admin.lugares.habilitar', [$this->otroCentro, 'albums']), ['ids' => []])
        ->assertNotFound();

    // Lo global, no.
    estandoEn($this->ana, $this->centro)->get(route('admin.nube'))->assertNotFound();
    estandoEn($this->ana, $this->centro)->post(route('admin.lugares.store'), ['nombre' => 'X', 'tipo' => 'centro'])->assertNotFound();
    estandoEn($this->ana, $this->centro)->patch(route('admin.usuarios.superadmin', $beto), ['superadmin' => true])->assertNotFound();
});

test('el admin de un Centro sube CDs y quedan en todos los Centros', function () {
    Storage::fake('local');

    estandoEn($this->ana, $this->centro)->get(route('admin.subir'))->assertOk();
    estandoEn($this->ana, $this->centro)
        ->post(route('admin.subir.store'), ['archivo' => Mp3DePrueba::crear(['album' => 'Coplas'])], ['Accept' => 'application/json'])
        ->assertCreated();

    expect(Album::sole()->lugares()->orderBy('lugares.id')->pluck('lugares.id')->all())
        ->toBe([$this->centro->id, $this->otroCentro->id]);

    // En el Anexo es coordinador: no sube.
    estandoEn($this->ana, $this->anexo)->get(route('admin.subir'))->assertNotFound();
});

/* ---------- Lo nuevo se ve en los Centros ---------- */

test('un álbum nuevo se ve en todos los Centros, no en los Anexos', function () {
    Storage::fake('local');

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.subir.store'), ['archivo' => Mp3DePrueba::crear(['album' => 'Coplas', 'artist' => 'Coro'])], ['Accept' => 'application/json'])
        ->assertCreated();

    $album = Album::sole();
    expect($album->lugares()->orderBy('lugares.id')->pluck('lugares.id')->all())
        ->toBe([$this->centro->id, $this->otroCentro->id]);

    // Si un admin lo saca de un Centro, subir otro tema del mismo CD no lo vuelve a poner.
    $album->lugares()->detach($this->otroCentro);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.subir.store'), ['archivo' => Mp3DePrueba::crear(['album' => 'Coplas', 'artist' => 'Coro', 'title' => 'Otro tema'], nombre: 'otro.mp3')], ['Accept' => 'application/json'])
        ->assertCreated();

    expect($album->lugares()->pluck('lugares.id')->all())->toBe([$this->centro->id]);
});

test('las playlists, scripts y carpetas nuevas siguen siendo privadas', function () {
    $this->actingAs($this->ana)->post(route('playlists.store'), ['nombre' => 'Mía']);

    expect(Playlist::sole()->lugares()->exists())->toBeFalse();
});

test('un Centro nuevo ve todos los álbumes; un Anexo nuevo, ninguno', function () {
    $album = Album::factory()->create();
    $jefa = User::factory()->admin()->create();

    $this->actingAs($jefa)->post(route('admin.lugares.store'), ['nombre' => 'Centro Nuevo', 'tipo' => Lugar::TIPO_CENTRO]);
    $this->actingAs($jefa)->post(route('admin.lugares.store'), ['nombre' => 'Anexo Nuevo', 'tipo' => Lugar::TIPO_ANEXO]);

    expect(Lugar::query()->where('nombre', 'Centro Nuevo')->sole()->albums()->pluck('albums.id')->all())->toBe([$album->id])
        ->and(Lugar::query()->where('nombre', 'Anexo Nuevo')->sole()->albums()->exists())->toBeFalse();
});

test('el admin de un Centro corrige lo que se ve en su Centro, y nada más', function () {
    $nuestro = Album::factory()->create(['titulo' => 'Nuestro']);
    $nuestro->lugares()->attach($this->centro);
    $nuestra = Pista::factory()->for($nuestro)->create();
    $ajeno = Album::factory()->create(['titulo' => 'Ajeno']);
    $ajeno->lugares()->attach($this->otroCentro);
    $ajena = Pista::factory()->for($ajeno)->create();

    estandoEn($this->ana, $this->centro)
        ->patch(route('albums.update', $nuestro), ['titulo' => 'Corregido', 'interprete' => 'Coro'])
        ->assertRedirect();
    estandoEn($this->ana, $this->centro)
        ->patch(route('pistas.update', $nuestra), ['titulo' => 'Tema corregido'])
        ->assertRedirect();
    expect($nuestro->fresh()->titulo)->toBe('Corregido')
        ->and($nuestra->fresh()->titulo)->toBe('Tema corregido');

    estandoEn($this->ana, $this->centro)->patch(route('albums.update', $ajeno), ['titulo' => 'X'])->assertNotFound();
    estandoEn($this->ana, $this->centro)->delete(route('albums.destroy', $ajeno))->assertNotFound();
    estandoEn($this->ana, $this->centro)->patch(route('pistas.update', $ajena), ['titulo' => 'X'])->assertNotFound();
    estandoEn($this->ana, $this->centro)->delete(route('pistas.destroy', $ajena))->assertNotFound();

    // Lo del superadmin sigue siendo suyo.
    estandoEn($this->ana, $this->centro)->post(route('albums.liberar', $nuestro))->assertNotFound();
    estandoEn($this->ana, $this->centro)->get(route('albums.descargar', $nuestro))->assertNotFound();
    estandoEn($this->ana, $this->centro)->get(route('pistas.descargar', $nuestra))->assertNotFound();

    // Borra lo que está sólo en su Centro.
    estandoEn($this->ana, $this->centro)->delete(route('albums.destroy', $nuestro))->assertRedirect(route('inicio'));
    expect(Album::find($nuestro->id))->toBeNull();
});

test('el admin de un Centro no borra lo que también se ve en otros lugares', function () {
    $compartido = Album::factory()->create();
    $compartido->lugares()->attach([$this->centro->id, $this->otroCentro->id]);
    $pista = Pista::factory()->for($compartido)->create();

    estandoEn($this->ana, $this->centro)->delete(route('albums.destroy', $compartido))
        ->assertRedirect()
        ->assertSessionHas('inertia.flash_data.toast.message', Album::SE_VE_EN_OTROS_LUGARES);
    estandoEn($this->ana, $this->centro)->delete(route('pistas.destroy', $pista))->assertRedirect();

    expect(Album::find($compartido->id))->not->toBeNull()
        ->and(Pista::find($pista->id))->not->toBeNull();

    // El superadmin, sí.
    $this->actingAs(User::factory()->admin()->create())
        ->delete(route('albums.destroy', $compartido))
        ->assertRedirect(route('inicio'));
    expect(Album::find($compartido->id))->toBeNull();
});

test('un editor no sube ni corrige el catálogo', function () {
    $album = Album::factory()->create();
    $album->lugares()->attach($this->otroCentro);
    $edu = User::factory()->create();
    $edu->lugares()->attach($this->otroCentro, ['rol' => User::ROL_EDITOR]);

    estandoEn($edu, $this->otroCentro)->get(route('admin.subir'))->assertNotFound();
    estandoEn($edu, $this->otroCentro)->patch(route('albums.update', $album), ['titulo' => 'X'])->assertNotFound();
    estandoEn($edu, $this->otroCentro)->delete(route('albums.destroy', $album))->assertNotFound();
});

test('aprueba a quien pidió su Centro, pero no bloquea ni aprueba a otros', function () {
    $dePalermo = User::factory()->pendiente()->create();
    $dePalermo->lugares()->attach($this->centro);
    $deBelgrano = User::factory()->pendiente()->create();
    $deBelgrano->lugares()->attach($this->otroCentro);
    $beto = User::factory()->create();
    $beto->lugares()->attach($this->centro);

    estandoEn($this->ana, $this->centro)
        ->patch(route('admin.usuarios.estado', $dePalermo), ['estado' => 'aprobado', 'lugares_vistos' => [$this->centro->id]])
        ->assertRedirect();
    expect($dePalermo->fresh()->estado)->toBe(User::ESTADO_APROBADO);

    estandoEn($this->ana, $this->centro)
        ->patch(route('admin.usuarios.estado', $deBelgrano), ['estado' => 'aprobado'])
        ->assertForbidden();
    estandoEn($this->ana, $this->centro)
        ->patch(route('admin.usuarios.estado', $beto), ['estado' => 'bloqueado'])
        ->assertForbidden();

    expect($deBelgrano->fresh()->estado)->toBe(User::ESTADO_PENDIENTE)
        ->and($beto->fresh()->estado)->toBe(User::ESTADO_APROBADO);
});

test('suma, saca y cambia el rol de personas sólo en su Centro', function () {
    $beto = User::factory()->create();
    $beto->lugares()->attach([$this->otroCentro->id => ['rol' => User::ROL_EDITOR]]);

    // Lo suma a Palermo; lo que pide para Belgrano no cuenta.
    estandoEn($this->ana, $this->centro)
        ->put(route('admin.usuarios.lugares', $beto), ['lugares' => [$this->centro->id]])
        ->assertRedirect();
    expect($beto->idsDeLugares())->toEqualCanonicalizing([$this->centro->id, $this->otroCentro->id]);

    estandoEn($this->ana, $this->centro)
        ->patch(route('admin.usuarios.rol', $beto), ['lugar' => $this->centro->id, 'rol' => 'editor'])
        ->assertRedirect();
    estandoEn($this->ana, $this->centro)
        ->patch(route('admin.usuarios.rol', $beto), ['lugar' => $this->otroCentro->id, 'rol' => 'admin'])
        ->assertForbidden();

    $roles = $beto->lugares()->pluck('lugar_user.rol', 'lugares.id')->all();
    expect($roles[$this->centro->id])->toBe('editor')
        ->and($roles[$this->otroCentro->id])->toBe('editor');

    // Lo saca de Palermo: Belgrano queda.
    estandoEn($this->ana, $this->centro)
        ->put(route('admin.usuarios.lugares', $beto), ['lugares' => []])
        ->assertRedirect();
    expect($beto->idsDeLugares())->toBe([$this->otroCentro->id]);
});

test('habilita contenido sólo en su Centro: los otros lugares quedan como estaban', function () {
    $album = Album::factory()->create();
    $album->lugares()->attach($this->otroCentro);

    estandoEn($this->ana, $this->centro)
        ->put(route('albums.lugares', $album), ['lugares' => [$this->centro->id, $this->anexo->id]])
        ->assertRedirect();
    expect($album->lugares()->pluck('lugares.id')->all())
        ->toEqualCanonicalizing([$this->centro->id, $this->otroCentro->id]);

    estandoEn($this->ana, $this->centro)
        ->put(route('albums.lugares', $album), ['lugares' => []])
        ->assertRedirect();
    expect($album->lugares()->pluck('lugares.id')->all())->toBe([$this->otroCentro->id]);
});

test('los temas que suma un admin de Centro habilitan sus álbumes sólo en su Centro', function () {
    $playlist = Playlist::factory()->for($this->ana)->create();
    $playlist->lugares()->attach([$this->centro->id, $this->otroCentro->id]);
    $pista = Pista::factory()->create();
    $pista->album->lugares()->attach($this->centro);

    estandoEn($this->ana, $this->centro)
        ->post(route('playlists.agregar', $playlist), ['pistas' => [$pista->id]])
        ->assertRedirect();

    expect($pista->album->lugares()->pluck('lugares.id')->all())->toBe([$this->centro->id]);
});

test('el admin de un Centro no suma a su Centro cuentas pendientes de otro lugar', function () {
    $pendiente = User::factory()->pendiente()->create();
    $pendiente->lugares()->attach($this->otroCentro);

    estandoEn($this->ana, $this->centro)
        ->put(route('admin.usuarios.lugares', $pendiente), ['lugares' => [$this->centro->id]])
        ->assertSessionHas('inertia.flash_data.toast.message', 'Sólo se suman al Centro cuentas ya aprobadas.');
    estandoEn($this->ana, $this->centro)
        ->put(route('admin.lugares.habilitar', [$this->centro, 'personas']), ['ids' => [$this->ana->id, $pendiente->id]])
        ->assertStatus(422);

    expect($pendiente->idsDeLugares())->toBe([$this->otroCentro->id]);
});

/* ---------- Superadmin ---------- */

test('el superadmin maneja todo y nombra a otros superadmins', function () {
    $jefa = User::factory()->admin()->create();

    $this->actingAs($jefa)->get(route('admin.usuarios'))
        ->assertInertia(fn ($p) => $p->where('esSuperadmin', true)->has('lugares', 3)->has('usuarios', 2));

    $this->actingAs($jefa)->patch(route('admin.usuarios.superadmin', $this->ana), ['superadmin' => true])->assertRedirect();
    expect($this->ana->fresh()->esSuperadmin())->toBeTrue();
});

test('convertir un Centro en Anexo deja a todos como coordinadores', function () {
    $jefa = User::factory()->admin()->create();

    $this->actingAs($jefa)
        ->patch(route('admin.lugares.update', $this->centro), ['nombre' => 'Centro Palermo', 'tipo' => 'anexo'])
        ->assertSessionHas('inertia.flash_data.toast.message', 'Lugar actualizado. Ahora es un Anexo: 1 persona pasó a coordinador.');

    expect($this->ana->lugares()->whereKey($this->centro->id)->sole()->pivot->rol)->toBe(User::ROL_COORDINADOR);
});

/* ---------- Sin conexión y descargas ---------- */

test('guardar sin conexión: editor y admin del lugar; descargar, sólo el superadmin', function () {
    $pista = Pista::factory()->create();
    $pista->album->lugares()->attach([$this->centro->id, $this->anexo->id]);

    $editor = User::factory()->create();
    $editor->lugares()->attach([$this->centro->id => ['rol' => User::ROL_EDITOR]]);
    $coordinador = User::factory()->create();
    $coordinador->lugares()->attach($this->centro);

    estandoEn($this->ana, $this->centro)->get(route('dispositivo'))->assertOk();
    estandoEn($editor, $this->centro)->get(route('dispositivo'))->assertOk();
    estandoEn($coordinador, $this->centro)->get(route('dispositivo'))->assertNotFound();
    // En el Anexo, Ana es coordinadora.
    estandoEn($this->ana, $this->anexo)->get(route('dispositivo'))->assertNotFound();

    estandoEn($this->ana, $this->centro)->get(route('pistas.descargar', $pista))->assertNotFound();
    estandoEn($this->ana, $this->centro)->get(route('albums.descargar', $pista->album))->assertNotFound();
    estandoEn($editor, $this->centro)->get(route('pistas.descargar', $pista))->assertNotFound();
});

/* ---------- Avisos ---------- */

test('la cuenta en espera les llega a los superadmins y a los admins de los Centros que pidió', function () {
    Notification::fake();
    config(['puya.admin_emails' => []]);
    User::factory()->admin()->create(['email' => 'jefa@tarpa.com']);
    $this->ana->update(['email' => 'ana@tarpa.com']);
    $deBelgrano = User::factory()->create(['email' => 'belgrano@tarpa.com']);
    $deBelgrano->lugares()->attach([$this->otroCentro->id => ['rol' => User::ROL_ADMIN]]);

    $nuevo = User::factory()->pendiente()->create();
    $nuevo->lugares()->attach([$this->centro->id, $this->anexo->id]);
    app(AvisarCuentaEnEspera::class)($nuevo);

    $emails = collect(Notification::sentNotifications()[AnonymousNotifiable::class] ?? [])
        ->flatMap(fn ($n) => $n[CuentaEnEspera::class] ?? [])
        ->map(fn ($e) => $e['notifiable']->routes['mail'])
        ->sort()->values()->all();

    expect($emails)->toBe(['ana@tarpa.com', 'jefa@tarpa.com']);
});
