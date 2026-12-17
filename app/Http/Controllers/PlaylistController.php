<?php

namespace App\Http\Controllers;

use App\Catalogo\FilaDePista;
use App\Models\Album;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Las playlists. Todas públicas: cualquier aprobado las ve y las escucha, y
 * cualquiera puede armar las suyas. Las edita su dueño, un editor o un admin.
 *
 * Además de temas, una playlist puede tener pausas: un silencio de la duración
 * que se elija, sin archivo de audio.
 *
 * El checkbox de cada fila es de cada oyente (items_desmarcados): marcar y
 * desmarcar lo puede hacer cualquiera, sobre cualquier playlist, y sólo le
 * cambia a él.
 */
class PlaylistController extends Controller
{
    private const MAXIMO_POR_VEZ = 500;

    /** Cuántos títulos repetidos se nombran en el aviso del modal. */
    private const REPETIDOS_EN_EL_AVISO = 5;

    /** Una hora, en segundos. */
    private const MAXIMO_DE_UNA_PAUSA = 3600;

    /** La nota de una pausa: un renglón corto. */
    private const MAXIMO_DE_UNA_NOTA = 120;

    public function show(Request $request, Playlist $playlist): Response
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $playlist->load(['user:id,name', 'items.pista.album']);

        $desmarcados = $usuario->desmarcados()
            ->whereIn('playlist_items.id', $playlist->items->modelKeys())
            ->pluck('playlist_items.id')
            ->flip();

        // Un tema o una pausa (un silencio sin archivo, de la duración que se eligió).
        $items = $playlist->items->map(fn (PlaylistItem $i) => $i->pista === null ? [
            'tipo' => 'pausa',
            'item' => $i->id,
            'marcada' => ! isset($desmarcados[$i->id]),
            'duracion' => (int) $i->pausa_seg,
            'nota' => $i->pausa_nota,
        ] : [
            'tipo' => 'tema',
            'item' => $i->id,
            'marcada' => ! isset($desmarcados[$i->id]),
            ...FilaDePista::de($i->pista),
        ]);

        return Inertia::render('playlists/Show', [
            'playlist' => [
                'id' => $playlist->id,
                'nombre' => $playlist->nombre,
                'descripcion' => $playlist->descripcion,
                'autor' => $playlist->user->name,
                'mia' => $playlist->user_id === $usuario->id,
                'editable' => $playlist->laPuedeEditar($usuario),
                // Las pausas suman: es lo que dura escucharla de punta a punta.
                'duracionTotal' => (int) $playlist->items->sum(fn (PlaylistItem $i) => $i->duracion()),
                'pausas' => $playlist->items->filter(fn (PlaylistItem $i) => $i->esPausa())->count(),
                // Un mosaico con las carátulas de los primeros álbumes distintos.
                'portadas' => $items->pluck('album.portada')->filter()->unique()->take(4)->values(),
            ],
            'items' => $items,
        ]);
    }

    /**
     * Crea una playlist. Si vienen pistas («Nueva playlist…» desde el menú de
     * un tema o un álbum) se le agregan y se vuelve a donde se estaba.
     */
    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'pistas' => ['nullable', 'array', 'max:'.self::MAXIMO_POR_VEZ],
            'pistas.*' => ['integer', 'exists:pistas,id'],
        ]);

        /** @var User $usuario */
        $usuario = $request->user();

        $playlist = $usuario->playlists()->create([
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
        ]);

        if (! empty($datos['pistas'])) {
            $n = $playlist->agregar(array_values($datos['pistas']));
            Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó «{$playlist->nombre}» con {$n} ".($n === 1 ? 'tema' : 'temas').'.']);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó la playlist «{$playlist->nombre}»."]);

        return redirect()->route('playlists.show', $playlist);
    }

    public function update(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $playlist->update($request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó la playlist.']);

        return back();
    }

    public function destroy(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $playlist->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se borró la playlist «{$playlist->nombre}»."]);

        return redirect()->route('inicio');
    }

    /**
     * Agrega temas al final: unos temas (`pistas`, en ese orden) o un álbum
     * entero (`album`, en el orden del disco). Lo usan el menú «Agregar a
     * playlist» y arrastrar canciones o álbumes sobre una playlist.
     */
    public function agregar(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        [$pistas, $album] = $this->queSeAgrega($request);

        $n = $playlist->agregar($pistas);

        $temas = $n === 1 ? 'Se agregó un tema' : "Se agregaron {$n} temas";
        $de = $album ? " de «{$album->titulo}»" : '';

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$temas}{$de} a «{$playlist->nombre}»."]);

        return back();
    }

    /**
     * Antes de agregar (el modal de confirmación): cuántos temas son y cuáles
     * ya están en la playlist. No escribe nada.
     */
    public function revisar(Request $request, Playlist $playlist): JsonResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        [$pistas, $album] = $this->queSeAgrega($request);

        $yaEstan = array_values(array_unique(array_intersect(
            $pistas,
            $playlist->items()->whereNotNull('pista_id')->pluck('pista_id')->map(fn ($id) => (int) $id)->all(),
        )));

        $titulos = Pista::query()->whereKey($yaEstan)->pluck('titulo', 'id');

        return response()->json([
            'temas' => count($pistas),
            'yaEstan' => count($yaEstan),
            // En el orden en que se agregarían, con tope: es un aviso, no una lista.
            'repetidos' => collect($yaEstan)->take(self::REPETIDOS_EN_EL_AVISO)->map(fn (int $id) => $titulos[$id])->values(),
            'album' => $album ? ['titulo' => $album->titulo, 'portada' => $album->urlPortada()] : null,
        ]);
    }

    /**
     * Las pistas que se agregan, en orden, y el álbum si vino uno entero.
     *
     * @return array{0: list<int>, 1: Album|null}
     */
    private function queSeAgrega(Request $request): array
    {
        $datos = $request->validate([
            'album' => ['required_without:pistas', 'nullable', 'integer', 'exists:albums,id'],
            'pistas' => ['required_without:album', 'nullable', 'array', 'min:1', 'max:'.self::MAXIMO_POR_VEZ],
            'pistas.*' => ['integer', 'exists:pistas,id'],
        ]);

        if (isset($datos['album'])) {
            $album = Album::query()->findOrFail((int) $datos['album']);
            $pistas = array_values($album->pistas()->pluck('id')->map(fn ($id) => (int) $id)->all());

            if ($pistas === []) {
                throw ValidationException::withMessages(['album' => 'Ese álbum no tiene temas.']);
            }

            return [$pistas, $album];
        }

        return [array_values(array_map('intval', $datos['pistas'])), null];
    }

    /** Una pausa (un silencio de `segundos`, con su nota) después de un ítem, o al final. */
    public function agregarPausa(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $datos = $request->validate([
            'segundos' => ['required', 'integer', 'min:1', 'max:'.self::MAXIMO_DE_UNA_PAUSA],
            'nota' => ['nullable', 'string', 'max:'.self::MAXIMO_DE_UNA_NOTA],
            'despues_de' => ['nullable', 'integer'],
        ]);

        $despuesDe = isset($datos['despues_de'])
            ? $playlist->items()->whereKey((int) $datos['despues_de'])->firstOrFail()
            : null;

        $playlist->agregarPausa((int) $datos['segundos'], $despuesDe, self::nota($datos));

        return back();
    }

    /** Cambiarle la duración y la nota a una pausa (el editor manda las dos). */
    public function cambiarPausa(Request $request, Playlist $playlist, PlaylistItem $item): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);
        abort_unless($item->esPausa(), 404);

        $datos = $request->validate([
            'segundos' => ['required', 'integer', 'min:1', 'max:'.self::MAXIMO_DE_UNA_PAUSA],
            'nota' => ['nullable', 'string', 'max:'.self::MAXIMO_DE_UNA_NOTA],
        ]);

        $item->update(['pausa_seg' => (int) $datos['segundos'], 'pausa_nota' => self::nota($datos)]);
        $playlist->touch();

        return back();
    }

    /**
     * La nota de una pausa, sin espacios de más; vacía, nula.
     *
     * @param  array<string, mixed>  $datos
     */
    private static function nota(array $datos): ?string
    {
        $nota = trim((string) ($datos['nota'] ?? ''));

        return $nota === '' ? null : $nota;
    }

    public function quitar(Request $request, Playlist $playlist, PlaylistItem $item): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $item->delete();

        return back();
    }

    /**
     * El orden nuevo, con todos los ítems de la playlist. Si falta o sobra
     * alguno (alguien la editó en otra pestaña), se rechaza y la pantalla se
     * vuelve a cargar con lo que hay.
     */
    public function ordenar(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $datos = $request->validate([
            'items' => ['required', 'array'],
            'items.*' => ['integer', 'distinct'],
        ]);

        $nuevos = array_map('intval', $datos['items']);
        $actuales = $playlist->items()->pluck('id')->all();

        if (count($nuevos) !== count($actuales) || array_diff($nuevos, $actuales) !== []) {
            throw ValidationException::withMessages([
                'items' => 'La playlist cambió mientras la ordenabas. Volvé a intentarlo.',
            ]);
        }

        DB::transaction(function () use ($nuevos) {
            foreach ($nuevos as $posicion => $id) {
                PlaylistItem::query()->whereKey($id)->update(['posicion' => $posicion + 1]);
            }
        });

        $playlist->touch();

        return back();
    }

    /** Marca o desmarca un tema, sólo para quien lo toca. */
    public function marcar(Request $request, Playlist $playlist, PlaylistItem $item): JsonResponse
    {
        $marcada = $request->validate(['marcada' => ['required', 'boolean']])['marcada'];

        $this->marcarPara($request, [$item->id], (bool) $marcada);

        return response()->json(['marcada' => (bool) $marcada]);
    }

    /** El checkbox del encabezado: todos marcados o todos desmarcados. */
    public function marcarTodos(Request $request, Playlist $playlist): JsonResponse
    {
        $marcada = (bool) $request->validate(['marcada' => ['required', 'boolean']])['marcada'];

        $this->marcarPara($request, array_values(array_map('intval', $playlist->items()->pluck('id')->all())), $marcada);

        return response()->json(['marcada' => $marcada]);
    }

    /**
     * @param  list<int>  $items
     */
    private function marcarPara(Request $request, array $items, bool $marcada): void
    {
        /** @var User $usuario */
        $usuario = $request->user();

        if ($marcada) {
            $usuario->desmarcados()->detach($items);
        } else {
            $usuario->desmarcados()->syncWithoutDetaching(
                array_fill_keys($items, ['created_at' => now()]),
            );
        }
    }

    private function soloQuienLaEdita(Request $request, Playlist $playlist): void
    {
        abort_unless($playlist->laPuedeEditar($request->user()), 403, 'Esta playlist la edita su dueño, un editor o un admin.');
    }
}
