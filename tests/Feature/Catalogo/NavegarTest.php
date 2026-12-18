<?php

use App\Catalogo\AgregarPista;
use App\Http\Middleware\LugarActual;
use App\Models\Album;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\User;

beforeEach(function () {
    $this->usuario = User::factory()->create();
});

/** Un álbum habilitado en el lugar del oyente de estos tests. */
function albumDe(string $titulo, ?string $interprete, array $extra = []): Album
{
    $album = Album::factory()->create(['titulo' => $titulo, 'interprete' => $interprete, 'clave' => sha1($titulo.$interprete)] + $extra);
    enLugar(test()->usuario, $album);

    return $album;
}

/* ---------- Intérpretes ---------- */

test('intérpretes: cada canción cuenta para el suyo o, si no tiene, para el del álbum', function () {
    $sosa = albumDe('Gracias a la vida', 'Mercedes Sosa');
    Pista::factory()->count(2)->for($sosa)->create(['interprete' => null]);

    // Un compilado: aporta a cada intérprete de sus temas, no a «Varios intérpretes».
    $varios = albumDe('Folklore de acá', AgregarPista::VARIOS_INTERPRETES);
    Pista::factory()->for($varios)->create(['interprete' => 'mercedes sosa']);
    Pista::factory()->for($varios)->create(['interprete' => 'Atahualpa Yupanqui']);

    $this->actingAs($this->usuario)
        ->get(route('interpretes'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('biblioteca/Interpretes')
            ->has('interpretes', 2)
            ->where('interpretes.0.nombre', 'Atahualpa Yupanqui')
            // Mayúsculas distintas, mismo intérprete.
            ->where('interpretes.1.canciones', 3)
            ->where('interpretes.1.albumes', 2)
            // Sin elegir, se muestra el primero.
            ->where('elegido.nombre', 'Atahualpa Yupanqui'));
});

test('intérpretes: el elegido muestra sus álbumes y en cuáles aparece', function () {
    $propio = albumDe('Gracias a la vida', 'Mercedes Sosa', ['anio' => 1971]);
    Pista::factory()->for($propio)->create(['interprete' => null]);

    $compilado = albumDe('Folklore de acá', AgregarPista::VARIOS_INTERPRETES);
    Pista::factory()->for($compilado)->create(['interprete' => 'Mercedes Sosa']);

    $ajeno = albumDe('Otro disco', 'Otra persona');
    Pista::factory()->for($ajeno)->create(['interprete' => null]);

    $this->actingAs($this->usuario)
        ->get(route('interpretes', ['nombre' => 'MERCEDES SOSA']))
        ->assertInertia(fn ($p) => $p
            ->where('elegido.nombre', 'Mercedes Sosa')
            ->has('elegido.albums', 1)
            ->where('elegido.albums.0.titulo', 'Gracias a la vida')
            ->has('elegido.apareceEn', 1)
            ->where('elegido.apareceEn.0.titulo', 'Folklore de acá'));
});

test('intérpretes con la biblioteca vacía', function () {
    $this->actingAs($this->usuario)
        ->get(route('interpretes'))
        ->assertInertia(fn ($p) => $p->has('interpretes', 0)->where('elegido', null));
});

/* ---------- Canciones ---------- */

test('canciones: todas, de a tandas, con su álbum', function () {
    $album = albumDe('El disco', 'Ana');
    Pista::factory()->count(3)->for($album)->create();

    $this->actingAs($this->usuario)
        ->get(route('canciones'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('biblioteca/Canciones')
            ->where('total', 3)
            ->where('orden', 'titulo')
            ->has('pistas.data', 3)
            ->where('pistas.data.0.album.titulo', 'El disco')
            ->where('pistas.data.0.enLaNube', false));
});

test('canciones: se ordena por cada columna, en los dos sentidos', function () {
    $a = albumDe('Alfa', 'Zoe', ['anio' => 2001, 'genero' => 'Tango']);
    $b = albumDe('Beta', 'Ana', ['anio' => 1990, 'genero' => 'Folklore']);
    Pista::factory()->for($a)->create(['titulo' => 'Uno', 'interprete' => null, 'duracion_seg' => 300, 'numero' => 1]);
    Pista::factory()->for($b)->create(['titulo' => 'Dos', 'interprete' => null, 'duracion_seg' => 100, 'numero' => 1]);
    Pista::factory()->for($b)->create(['titulo' => 'Tres', 'interprete' => null, 'duracion_seg' => 200, 'numero' => 2]);

    $titulos = fn (array $query) => collect(
        $this->actingAs($this->usuario)->get(route('canciones', $query))->viewData('page')['props']['pistas']['data']
    )->pluck('titulo')->all();

    expect($titulos([]))->toBe(['Dos', 'Tres', 'Uno'])
        ->and($titulos(['orden' => 'titulo', 'dir' => 'desc']))->toBe(['Uno', 'Tres', 'Dos'])
        // El intérprete sale del álbum; dentro del álbum, por número.
        ->and($titulos(['orden' => 'interprete']))->toBe(['Dos', 'Tres', 'Uno'])
        ->and($titulos(['orden' => 'album']))->toBe(['Uno', 'Dos', 'Tres'])
        ->and($titulos(['orden' => 'album', 'dir' => 'desc']))->toBe(['Dos', 'Tres', 'Uno'])
        ->and($titulos(['orden' => 'anio']))->toBe(['Dos', 'Tres', 'Uno'])
        ->and($titulos(['orden' => 'genero', 'dir' => 'desc']))->toBe(['Uno', 'Dos', 'Tres'])
        ->and($titulos(['orden' => 'duracion']))->toBe(['Dos', 'Tres', 'Uno']);
});

test('canciones: un orden inventado no llega a la consulta', function () {
    $this->actingAs($this->usuario)
        ->get(route('canciones', ['orden' => 'id; drop table pistas']))
        ->assertSessionHasErrors('orden');
});

test('canciones: un pendiente no entra', function () {
    $this->actingAs(User::factory()->pendiente()->create())
        ->get(route('canciones'))
        ->assertRedirect(route('espera'));
});

/* ---------- Buscador ---------- */

test('el buscador agrupa álbumes, intérpretes y canciones', function () {
    $album = albumDe('Zambas del norte', 'Ana');
    Pista::factory()->for($album)->create(['titulo' => 'Zamba de mi esperanza', 'interprete' => null]);
    Pista::factory()->for($album)->create(['titulo' => 'Vidala', 'interprete' => 'Zambrano']);
    Pista::factory()->for(albumDe('Otro', 'Beto'))->create(['titulo' => 'Chacarera', 'interprete' => null]);

    $this->actingAs($this->usuario)
        ->get(route('buscar', ['q' => 'zamb']))
        ->assertOk()
        ->assertInertia(fn ($p) => $p
            ->component('biblioteca/Buscar')
            ->where('q', 'zamb')
            ->has('albums', 1)
            ->has('interpretes', 1)
            ->where('interpretes.0.nombre', 'Zambrano')
            ->where('totalPistas', 2)
            ->has('pistas', 2));
});

test('el buscador no distingue acentos ni mayúsculas', function () {
    Pista::factory()->for(albumDe('Disco', 'Ana'))->create(['titulo' => 'Canción del árbol']);

    $this->actingAs($this->usuario)
        ->get(route('buscar', ['q' => 'CANCION DEL ARBOL']))
        ->assertInertia(fn ($p) => $p->has('pistas', 1));
});

test('el buscador busca un % tal cual, no como comodín', function () {
    $album = albumDe('Disco', 'Ana');
    Pista::factory()->for($album)->create(['titulo' => '100% folklore', 'interprete' => 'Ana']);
    Pista::factory()->for($album)->create(['titulo' => '100 años', 'interprete' => 'Ana']);

    $this->actingAs($this->usuario)
        ->get(route('buscar', ['q' => '100%']))
        ->assertInertia(fn ($p) => $p->has('pistas', 1)->where('pistas.0.titulo', '100% folklore'));
});

test('el buscador con menos de dos letras no busca', function () {
    Pista::factory()->for(albumDe('Ana', 'Ana'))->create();

    $this->actingAs($this->usuario)
        ->get(route('buscar', ['q' => 'a']))
        ->assertInertia(fn ($p) => $p->has('albums', 0)->has('pistas', 0));
});

/* ---------- Lo que no está en sus lugares ---------- */

test('álbumes, intérpretes, canciones y el buscador muestran sólo lo de sus lugares', function () {
    $suyo = albumDe('Gracias a la vida', 'Mercedes Sosa');
    Pista::factory()->for($suyo)->create(['titulo' => 'Zamba suya', 'interprete' => null]);

    // De otro lugar: existe, pero para este oyente no.
    $ajeno = Album::factory()->create(['titulo' => 'Otro disco', 'interprete' => 'Atahualpa Yupanqui', 'clave' => 'ajeno']);
    Pista::factory()->for($ajeno)->create(['titulo' => 'Zamba ajena', 'interprete' => null]);
    $otroLugar = Lugar::factory()->create();
    $ajeno->lugares()->attach($otroLugar);

    $this->actingAs($this->usuario);

    $this->get(route('inicio'))->assertInertia(fn ($p) => $p->has('albums', 1)->where('albums.0.titulo', 'Gracias a la vida'));
    $this->get(route('interpretes'))->assertInertia(fn ($p) => $p->has('interpretes', 1)->where('interpretes.0.nombre', 'Mercedes Sosa'));
    $this->get(route('canciones'))->assertInertia(fn ($p) => $p->where('total', 1));
    $this->get(route('buscar', ['q' => 'zamba']))->assertInertia(fn ($p) => $p->has('pistas', 1)->where('pistas.0.titulo', 'Zamba suya'));
    $this->get(route('buscar', ['q' => 'otro']))->assertInertia(fn ($p) => $p->has('albums', 0));
    $this->get(route('albums.show', $ajeno))->assertNotFound();

    // Sumado al otro lugar, ve lo de ese lugar cuando dice que está ahí: un
    // lugar a la vez.
    $this->usuario->lugares()->attach($otroLugar);
    $this->withSession([LugarActual::SESION => $otroLugar->id])
        ->get(route('inicio'))->assertInertia(fn ($p) => $p->has('albums', 1)->where('albums.0.titulo', 'Otro disco'));

    // Un admin ve todo, esté donde esté.
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('canciones'))->assertInertia(fn ($p) => $p->where('total', 2));
});
