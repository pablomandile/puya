<?php

namespace App\Http\Controllers;

use App\Catalogo\FilaDePista;
use App\Lugares\Habilitar;
use App\Lugares\LugaresDeItem;
use App\Models\Album;
use App\Models\Carpeta;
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
 * Las playlists. Cualquiera arma las suyas; las ven su dueño, el superadmin y
 * quien está en un lugar donde un admin la habilitó. Las edita su dueño, el
 * superadmin o un editor o admin del lugar donde se ve.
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

    /** Lo que ve un coordinador o un editor al crear algo que nadie más ve todavía. */
    public const AVISO_PRIVADA = 'La ven solo vos y el superadmin. Para que la vean en un lugar, pedile a un admin que la habilite.';

    public function show(Request $request, Playlist $playlist): Response
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($playlist->esVisiblePara($usuario));

        $playlist->load(['user:id,name', 'carpeta:id,nombre', 'items.pista.album']);

        /*
         * Un tema de un álbum que no está habilitado en sus lugares (lo sumó
         * alguien que sí lo ve) aparece, pero no suena: queda en gris.
         */
        $escuchables = Album::query()
            ->visiblesPara($usuario)
            ->whereIn('id', $playlist->items->pluck('pista.album_id')->filter()->unique()->values())
            ->pluck('id')
            ->flip();

        $desmarcados = $usuario->desmarcados()
            ->whereIn('playlist_items.id', $playlist->items->modelKeys())
            ->pluck('playlist_items.id')
            ->flip();

        /*
         * Las partes de un tema dividido, numeradas en el orden del archivo
         * (Parte 1, Parte 2…), y cuáles tienen otra que las continúa.
         */
        $partes = $playlist->items->filter(fn (PlaylistItem $i) => $i->pista !== null && $i->esParte());
        $numeroDeParte = [];

        foreach ($partes->groupBy('pista_id') as $grupo) {
            foreach ($grupo->sortBy(fn (PlaylistItem $i) => $i->inicio())->values() as $n => $parte) {
                $numeroDeParte[$parte->id] = $n + 1;
            }
        }
        $continuan = $partes->mapWithKeys(fn (PlaylistItem $i) => [
            $i->id => $i->hasta_seg !== null && $partes->contains(
                fn (PlaylistItem $otra) => $otra->pista_id === $i->pista_id && $otra->desde_seg === $i->hasta_seg && $otra->id !== $i->id,
            ),
        ]);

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
            'escuchable' => isset($escuchables[$i->pista->album_id]),
            ...FilaDePista::de($i->pista),
            // Si es una parte: el tramo del archivo que suena, y lo que dura.
            'desde' => $i->desde_seg,
            'hasta' => $i->hasta_seg,
            'duracion' => $i->duracion(),
            'duracionTema' => $i->pista->duracion_seg,
            'parte' => $numeroDeParte[$i->id] ?? null,
            'continua' => $continuan[$i->id] ?? false,
        ]);

        return Inertia::render('playlists/Show', [
            'playlist' => [
                'id' => $playlist->id,
                'nombre' => $playlist->nombre,
                'descripcion' => $playlist->descripcion,
                'autor' => $playlist->user->name,
                'mia' => $playlist->user_id === $usuario->id,
                'editable' => $playlist->laPuedeEditar($usuario),
                // La carpeta donde está («Retiro de enero ›»), si está en una.
                'carpeta' => $playlist->carpeta ? ['id' => $playlist->carpeta->id, 'nombre' => $playlist->carpeta->nombre] : null,
                // Las pausas suman: es lo que dura escucharla de punta a punta.
                'duracionTotal' => (int) $playlist->items->sum(fn (PlaylistItem $i) => $i->duracion()),
                'pausas' => $playlist->items->filter(fn (PlaylistItem $i) => $i->esPausa())->count(),
                // Un mosaico con las carátulas de los primeros álbumes distintos. Sólo
                // de los que se ven: la carátula de uno que no, da 404.
                'portadas' => $items->filter(fn (array $i) => $i['escuchable'] ?? false)
                    ->pluck('album.portada')->filter()->unique()->take(4)->values(),
            ],
            'items' => $items,
            'lugares' => fn () => LugaresDeItem::de($playlist, $usuario),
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
            // «Nueva playlist adentro», desde la página de una carpeta.
            'carpeta_id' => ['nullable', 'integer', 'exists:carpetas,id'],
        ]);

        $usuario = $this->usuario($request);
        $pistas = $this->soloEscuchables($usuario, array_values(array_map(intval(...), $datos['pistas'] ?? [])));

        $carpeta = null;
        if (isset($datos['carpeta_id'])) {
            $carpeta = Carpeta::query()->visiblesPara($usuario)->findOrFail((int) $datos['carpeta_id']);
            abort_unless($carpeta->laPuedeEditar($usuario), 403);
        }

        $playlist = $usuario->playlists()->create([
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'carpeta_id' => $carpeta?->id,
        ]);

        // Nueva, no está en ningún lugar: quien no es admin tiene que saberlo.
        // Adentro de una carpeta, en cambio, se ve donde se ve la carpeta.
        $privada = $usuario->esAdmin() || $carpeta !== null ? '' : ' '.self::AVISO_PRIVADA;

        if ($pistas !== []) {
            $n = $playlist->agregar($pistas);
            Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó «{$playlist->nombre}» con {$n} ".($n === 1 ? 'tema' : 'temas').'.'.$privada]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó la playlist «{$playlist->nombre}».".$privada]);

        return redirect()->route('playlists.show', $playlist);
    }

    /** Duplicar: la puede copiar cualquiera que la vea, y la copia es suya. */
    public function duplicar(Request $request, Playlist $playlist): RedirectResponse
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($playlist->esVisiblePara($usuario));

        $copia = $playlist->duplicarPara($usuario);

        // Como al crear una: suelta, no está en ningún lugar.
        $privada = $usuario->esAdmin() || $copia->carpeta_id !== null ? '' : ' '.self::AVISO_PRIVADA;

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó «{$copia->nombre}».".$privada]);

        return redirect()->route('playlists.show', $copia);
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
    public function agregar(Request $request, Playlist $playlist, Habilitar $habilitar): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        [$pistas, $album] = $this->queSeAgrega($request);

        $n = $playlist->agregar($pistas);

        /*
         * Si la suma un admin a una playlist que ya está en lugares, los álbumes
         * de ESTOS temas se habilitan ahí también (un admin de Centro, sólo en
         * su Centro). Si la suma otro, no: eso lo decide un admin. Los que ya
         * faltaban (temas que sumó otra persona) no se completan de paso: el
         * admin los ve como faltantes.
         */
        $usuario = $this->usuario($request);
        $sumados = $usuario->esAdmin() ? $habilitar->pistasNuevas($playlist, $pistas, $usuario->lugaresQueAdministra()) : 0;

        $temas = $n === 1 ? 'Se agregó un tema' : "Se agregaron {$n} temas";
        $de = $album ? " de «{$album->titulo}»" : '';
        $tambien = match ($sumados) {
            0 => '',
            1 => ' Su álbum se habilitó en los lugares de la playlist.',
            default => " Sus {$sumados} álbumes se habilitaron en los lugares de la playlist.",
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$temas}{$de} a «{$playlist->nombre}».{$tambien}"]);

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

        $usuario = $this->usuario($request);

        if (isset($datos['album'])) {
            $album = Album::query()->visiblesPara($usuario)->findOrFail((int) $datos['album']);
            $pistas = array_values($album->pistas()->pluck('id')->map(fn ($id) => (int) $id)->all());

            if ($pistas === []) {
                throw ValidationException::withMessages(['album' => 'Ese álbum no tiene temas.']);
            }

            return [$pistas, $album];
        }

        $pistas = array_values(array_map('intval', $datos['pistas']));

        if (count($this->soloEscuchables($usuario, $pistas)) !== count($pistas)) {
            throw ValidationException::withMessages(['pistas' => 'Alguno de esos temas no está habilitado para vos.']);
        }

        return [$pistas, null];
    }

    /**
     * Las que puede escuchar, en el mismo orden (y con las repetidas).
     *
     * @param  list<int>  $pistas
     * @return list<int>
     */
    private function soloEscuchables(User $usuario, array $pistas): array
    {
        if ($pistas === [] || $usuario->esSuperadmin()) {
            return $pistas;
        }

        $si = Pista::query()->escuchablesPara($usuario)->whereKey(array_unique($pistas))->pluck('id')->flip();

        return array_values(array_filter($pistas, fn (int $id) => isset($si[$id])));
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

    /**
     * Corta un tema en dos en el segundo `en` del archivo, para poder meter una
     * pausa en el medio. Cada parte dura por lo menos un segundo.
     */
    public function dividir(Request $request, Playlist $playlist, PlaylistItem $item): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);
        $item->loadMissing('pista');
        abort_if($item->esPausa() || $item->pista === null, 404);

        $en = (int) $request->validate([
            'en' => ['required', 'integer', 'min:'.($item->inicio() + 1), 'max:'.max(0, $item->fin() - 1)],
        ], [
            'en.min' => 'El corte tiene que caer adentro del tema (o de la parte).',
            'en.max' => 'El corte tiene que caer adentro del tema (o de la parte).',
        ])['en'];

        $playlist->dividir($item, $en);

        return back();
    }

    /** Dónde empieza y dónde termina una parte, en segundos del archivo. */
    public function cambiarTramo(Request $request, Playlist $playlist, PlaylistItem $item): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);
        $item->loadMissing('pista');
        abort_if($item->esPausa() || $item->pista === null, 404);

        $total = (int) $item->pista->duracion_seg;
        $datos = $request->validate([
            'desde' => ['required', 'integer', 'min:0', 'lt:hasta'],
            'hasta' => ['required', 'integer', 'min:1', 'max:'.$total],
        ], [
            'desde.lt' => 'El inicio tiene que ser antes que el fin.',
            'hasta.max' => 'El tema dura '.intdiv($total, 60).':'.str_pad((string) ($total % 60), 2, '0', STR_PAD_LEFT).': el fin no puede pasarse.',
        ]);

        $item->update([
            'desde_seg' => (int) $datos['desde'] === 0 ? null : (int) $datos['desde'],
            'hasta_seg' => (int) $datos['hasta'] === $total ? null : (int) $datos['hasta'],
        ]);
        $playlist->touch();

        return back();
    }

    /** Une una parte con la que la continúa en el archivo. */
    public function unir(Request $request, Playlist $playlist, PlaylistItem $item): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);
        abort_if($item->esPausa(), 404);

        $continuacion = $playlist->continuacionDe($item);
        abort_if($continuacion === null, 422, 'Esta parte no tiene otra que la continúe.');

        $playlist->unir($item, $continuacion);

        return back();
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
        $this->soloSiLoPuedeVer($playlist->esVisiblePara($this->usuario($request)));

        $marcada = $request->validate(['marcada' => ['required', 'boolean']])['marcada'];

        $this->marcarPara($request, [$item->id], (bool) $marcada);

        return response()->json(['marcada' => (bool) $marcada]);
    }

    /** El checkbox del encabezado: todos marcados o todos desmarcados. */
    public function marcarTodos(Request $request, Playlist $playlist): JsonResponse
    {
        $this->soloSiLoPuedeVer($playlist->esVisiblePara($this->usuario($request)));

        $marcada = (bool) $request->validate(['marcada' => ['required', 'boolean']])['marcada'];

        $this->marcarPara($request, array_values(array_map('intval', $playlist->items()->pluck('id')->all())), $marcada);

        return response()->json(['marcada' => $marcada]);
    }

    /**
     * @param  list<int>  $items
     */
    private function marcarPara(Request $request, array $items, bool $marcada): void
    {
        $usuario = $this->usuario($request);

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
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($playlist->esVisiblePara($usuario));

        abort_unless($playlist->laPuedeEditar($usuario), 403, 'Esta playlist la edita su dueño, un admin o un editor.');
    }
}
