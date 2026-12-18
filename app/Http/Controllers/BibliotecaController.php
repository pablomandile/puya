<?php

namespace App\Http\Controllers;

use App\Catalogo\Buscar;
use App\Catalogo\FilaDePista;
use App\Catalogo\Interpretes;
use App\Catalogo\TarjetaDeAlbum;
use App\Models\Album;
use App\Models\Pista;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Las vistas de la biblioteca: Álbumes, Intérpretes, Canciones y el buscador.
 * Cada persona ve sólo lo habilitado en el lugar donde está; el superadmin, todo.
 */
class BibliotecaController extends Controller
{
    private const CANCIONES_POR_TANDA = 100;

    /**
     * Cómo se ordena Canciones por cada columna. El id al final de todo deja el
     * orden estable, así el scroll infinito no repite ni saltea filas.
     *
     * @var array<string, list<string>>
     */
    private const ORDENES = [
        'titulo' => ['pistas.titulo'],
        'interprete' => [Interpretes::EXPRESION, 'albums.titulo', 'pistas.disco', 'pistas.numero'],
        'album' => ['albums.titulo', 'pistas.disco', 'pistas.numero'],
        'anio' => ['coalesce(pistas.anio, albums.anio)', 'albums.titulo', 'pistas.disco', 'pistas.numero'],
        'genero' => ['coalesce(pistas.genero, albums.genero)', Interpretes::EXPRESION, 'albums.titulo', 'pistas.numero'],
        'duracion' => ['pistas.duracion_seg'],
    ];

    public function index(Request $request): Response
    {
        $albums = Album::query()
            ->visiblesPara($this->usuario($request))
            ->orderByRaw('interprete is null')
            ->orderBy('interprete')
            ->orderBy('titulo')
            ->get()
            ->map(fn (Album $a) => TarjetaDeAlbum::de($a));

        return Inertia::render('Biblioteca', [
            'albums' => $albums,
        ]);
    }

    public function interpretes(Request $request): Response
    {
        $usuario = $this->usuario($request);
        $interpretes = Interpretes::todos($usuario);

        // Sin elegir, el primero: como un reproductor de escritorio, que nunca
        // muestra la columna de la derecha vacía.
        $nombre = $request->string('nombre')->trim()->toString() ?: ($interpretes->first()['nombre'] ?? null);

        $elegido = null;

        if ($nombre !== null) {
            $albums = Album::query()
                ->whereIn('id', Interpretes::albumesDe($usuario, $nombre))
                ->orderByRaw('anio is null')
                ->orderBy('anio')
                ->orderBy('titulo')
                ->get();

            /*
             * Los suyos y en los que «aparece» (compilados, discos de otro). Se
             * compara en MySQL para que valgan las mismas reglas de mayúsculas
             * y acentos que al agrupar.
             */
            $suyos = Album::query()
                ->whereIn('id', $albums->modelKeys())
                ->where('interprete', $nombre)
                ->pluck('id')
                ->all();

            [$propios, $otros] = $albums->partition(fn (Album $a) => in_array($a->id, $suyos, true));

            $elegido = [
                'nombre' => $interpretes->first(fn ($i) => mb_strtolower($i['nombre']) === mb_strtolower($nombre))['nombre'] ?? $nombre,
                'albums' => $propios->values()->map(fn (Album $a) => TarjetaDeAlbum::de($a)),
                'apareceEn' => $otros->values()->map(fn (Album $a) => TarjetaDeAlbum::de($a)),
            ];
        }

        return Inertia::render('biblioteca/Interpretes', [
            'interpretes' => $interpretes,
            'elegido' => $elegido,
        ]);
    }

    public function canciones(Request $request): Response
    {
        $datos = $request->validate([
            'orden' => ['nullable', Rule::in(array_keys(self::ORDENES))],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $orden = $datos['orden'] ?? 'titulo';
        $dir = $datos['dir'] ?? 'asc';

        $usuario = $this->usuario($request);
        $consulta = $this->pistasConAlbum($usuario);

        foreach (self::ORDENES[$orden] as $i => $columna) {
            // Los que no tienen el dato, al final en los dos sentidos.
            $consulta->orderByRaw("{$columna} is null");
            // Sólo la primera columna sigue el sentido elegido; las demás desempatan.
            $consulta->orderByRaw($columna.($i === 0 && $dir === 'desc' ? ' desc' : ' asc'));
        }

        $consulta->orderBy('pistas.id');

        return Inertia::render('biblioteca/Canciones', [
            'orden' => $orden,
            'dir' => $dir,
            'total' => Pista::query()->escuchablesPara($usuario)->count(),
            'pistas' => Inertia::scroll(fn () => tap(
                $consulta->paginate(self::CANCIONES_POR_TANDA),
                fn ($pagina) => $pagina->setCollection($pagina->getCollection()->map(fn (Pista $p) => FilaDePista::de($p))),
            )),
        ]);
    }

    /**
     * Una sola caja que busca en álbumes, intérpretes y canciones.
     */
    public function buscar(Request $request): Response
    {
        $q = $request->string('q')->trim()->limit(100, '')->toString();

        if (mb_strlen($q) < Buscar::MINIMO) {
            return Inertia::render('biblioteca/Buscar', [
                'q' => $q,
                'albums' => [],
                'interpretes' => [],
                'pistas' => [],
                'totalPistas' => 0,
            ]);
        }

        $patron = Buscar::patron($q);
        $usuario = $this->usuario($request);

        $albums = Album::query()
            ->visiblesPara($usuario)
            ->where(fn (Builder $w) => $w
                ->whereRaw("titulo like ? escape '!'", [$patron])
                ->orWhereRaw("interprete like ? escape '!'", [$patron]))
            ->orderBy('titulo')
            ->limit(12)
            ->get();

        $pistas = $this->pistasConAlbum($usuario)
            ->where(fn (Builder $w) => $w
                ->whereRaw("pistas.titulo like ? escape '!'", [$patron])
                ->orWhereRaw(Interpretes::EXPRESION." like ? escape '!'", [$patron])
                ->orWhereRaw("pistas.compositor like ? escape '!'", [$patron]));

        $totalPistas = (clone $pistas)->count();

        return Inertia::render('biblioteca/Buscar', [
            'q' => $q,
            'albums' => $albums->map(fn (Album $a) => TarjetaDeAlbum::de($a)),
            'interpretes' => Interpretes::todos($usuario, $q, 12),
            'pistas' => $pistas
                ->orderBy('pistas.titulo')
                ->orderBy('pistas.id')
                ->limit(50)
                ->get()
                ->map(fn (Pista $p) => FilaDePista::de($p)),
            'totalPistas' => $totalPistas,
        ]);
    }

    /** @return Builder<Pista> */
    private function pistasConAlbum(User $usuario): Builder
    {
        return Pista::query()
            ->escuchablesPara($usuario)
            ->join('albums', 'albums.id', '=', 'pistas.album_id')
            ->select('pistas.*')
            ->with('album');
    }
}
