<?php

namespace App\Http\Controllers;

use App\Catalogo\FilaDePista;
use App\Lugares\Habilitar;
use App\Lugares\LugaresDeItem;
use App\Models\Actividad;
use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\PlaylistBloque;
use App\Models\PlaylistCambio;
use App\Models\PlaylistItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $playlist->load(['user:id,name', 'carpeta:id,nombre', 'items.pista.album', 'bloques']);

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
            'bloque' => $i->bloque_id,
            'marcada' => ! isset($desmarcados[$i->id]),
            'duracion' => (int) $i->pausa_seg,
            'nota' => $i->pausa_nota,
        ] : [
            'tipo' => 'tema',
            'item' => $i->id,
            'bloque' => $i->bloque_id,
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
                'esGrupo' => $playlist->es_grupo,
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
            // Los bloques que quedaron al insertar grupos (cada ítem dice en cuál está).
            'bloques' => $playlist->bloques->sortBy('id')->map(fn (PlaylistBloque $b) => [
                'id' => $b->id,
                'padre' => $b->padre_id,
                'nombre' => $b->nombre,
            ])->values(),
            // Deshacer y rehacer: sólo para quien la edita.
            'historial' => $playlist->laPuedeEditar($usuario) ? [
                'deshacer' => self::paraElBoton($playlist->paraDeshacer()),
                'rehacer' => self::paraElBoton($playlist->paraRehacer()),
            ] : null,
            'lugares' => fn () => LugaresDeItem::de($playlist, $usuario),
        ]);
    }

    /**
     * Lo que muestra el botón de deshacer o rehacer: qué cambio es, quién lo
     * hizo y cuándo.
     *
     * @return array{id: int, descripcion: string, autor: string|null, cuando: string|null}|null
     */
    private static function paraElBoton(?PlaylistCambio $cambio): ?array
    {
        return $cambio === null ? null : [
            'id' => $cambio->id,
            'descripcion' => $cambio->descripcion,
            'autor' => $cambio->user?->name,
            'cuando' => $cambio->created_at?->toIso8601String(),
        ];
    }

    /** Deshace el último cambio. Viene su id: si ya no es el último, no se toca nada. */
    public function deshacer(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $id = (int) $request->validate(['cambio' => ['required', 'integer']])['cambio'];
        $cambio = $playlist->deshacer($this->usuario($request), $id);

        if ($cambio === null) {
            throw ValidationException::withMessages(['cambio' => 'La playlist cambió mientras tanto: mirá cómo quedó antes de deshacer.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se deshizo: {$cambio->descripcion}."]);

        return back();
    }

    /** Vuelve a hacer el último cambio deshecho. */
    public function rehacer(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $id = (int) $request->validate(['cambio' => ['required', 'integer']])['cambio'];
        $cambio = $playlist->rehacer($this->usuario($request), $id);

        if ($cambio === null) {
            throw ValidationException::withMessages(['cambio' => 'La playlist cambió mientras tanto: mirá cómo quedó antes de rehacer.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se rehízo: {$cambio->descripcion}."]);

        return back();
    }

    /**
     * Crea una playlist. Si vienen pistas («Nueva playlist…» desde el menú de
     * un tema o un álbum) se le agregan y se vuelve a donde se estaba. Si
     * vienen ítems (filas elegidas de otra playlist), se copian tal cual.
     */
    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'pistas' => ['nullable', 'array', 'max:'.self::MAXIMO_POR_VEZ],
            'pistas.*' => ['integer', 'exists:pistas,id'],
            'items' => ['nullable', 'array', 'max:'.self::MAXIMO_POR_VEZ],
            'items.*' => ['integer', 'exists:playlist_items,id'],
            // «Nueva playlist adentro», desde la página de una carpeta.
            'carpeta_id' => ['nullable', 'integer', 'exists:carpetas,id'],
            // Un grupo: una playlist para insertar en otras.
            'grupo' => ['nullable', 'boolean'],
        ]);

        $usuario = $this->usuario($request);
        $pistas = $this->soloEscuchables($usuario, array_values(array_map(intval(...), $datos['pistas'] ?? [])));
        $items = ($datos['items'] ?? []) !== [] ? $this->itemsQueSeCopian($usuario, $datos['items']) : null;

        $carpeta = null;
        if (isset($datos['carpeta_id'])) {
            $carpeta = Carpeta::query()->visiblesPara($usuario)->findOrFail((int) $datos['carpeta_id']);
            abort_unless($carpeta->laPuedeEditar($usuario), 403);
        }

        $playlist = $usuario->playlists()->create([
            'nombre' => $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'carpeta_id' => $carpeta?->id,
            'es_grupo' => (bool) ($datos['grupo'] ?? false),
        ]);
        $que = $playlist->es_grupo ? 'el grupo' : 'la playlist';

        // Nueva, no está en ningún lugar: quien no es admin tiene que saberlo.
        // Adentro de una carpeta, en cambio, se ve donde se ve la carpeta.
        $privada = $usuario->esAdmin() || $carpeta !== null ? '' : ' '.self::AVISO_PRIVADA;

        if ($items !== null) {
            $cuenta = $playlist->copiarItems($items);
            Actividad::registrar($usuario, $playlist, "Creó {$que} con ".self::cuantos($cuenta));
            Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó «{$playlist->nombre}» con ".self::cuantos($cuenta).'.'.$privada]);

            return back();
        }

        if ($pistas !== []) {
            $n = $playlist->agregar($pistas);
            Actividad::registrar($usuario, $playlist, "Creó {$que} con ".self::temas($n));
            Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó «{$playlist->nombre}» con {$n} ".($n === 1 ? 'tema' : 'temas').'.'.$privada]);

            return back();
        }

        Actividad::registrar($usuario, $playlist, "Creó {$que}");
        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó {$que} «{$playlist->nombre}».".$privada]);

        return redirect()->route('playlists.show', $playlist);
    }

    /** Duplicar: la puede copiar cualquiera que la vea, y la copia es suya. */
    public function duplicar(Request $request, Playlist $playlist): RedirectResponse
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($playlist->esVisiblePara($usuario));

        $copia = $playlist->duplicarPara($usuario);
        Actividad::registrar($usuario, $copia, "La creó duplicando «{$playlist->nombre}»");

        // Como al crear una: suelta, no está en ningún lugar.
        $privada = $usuario->esAdmin() || $copia->carpeta_id !== null ? '' : ' '.self::AVISO_PRIVADA;

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó «{$copia->nombre}».".$privada]);

        return redirect()->route('playlists.show', $copia);
    }

    public function update(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
        ]);

        $nombre = $datos['nombre'] !== $playlist->nombre;
        $descripcion = ($datos['descripcion'] ?? null) !== $playlist->descripcion;
        $que = match (true) {
            $nombre && $descripcion => "Le cambió el nombre (era «{$playlist->nombre}») y la descripción",
            $nombre => "Le cambió el nombre (era «{$playlist->nombre}»)",
            default => 'Le cambió la descripción',
        };

        $playlist->cambiar($this->usuario($request), $que, fn () => $playlist->update($datos));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó la playlist.']);

        return back();
    }

    public function destroy(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        Actividad::registrar($this->usuario($request), $playlist, 'Borró la playlist ('.self::temas($playlist->items()->count()).')');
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

        [$pistas, $album, $items] = $this->queSeAgrega($request);

        $que = $items === null
            ? 'Agregó '.self::temas(count($pistas)).($album ? " de «{$album->titulo}»" : '')
            : 'Agregó '.self::cuantos(['temas' => count($pistas), 'pausas' => count($items) - count($pistas)]).' copiados de otra playlist';

        [$n, $cuenta] = $playlist->cambiar($this->usuario($request), $que, fn () => $items === null
            ? [$playlist->agregar($pistas), null]
            : [0, $playlist->copiarItems($items)]);

        /*
         * Si la suma un admin a una playlist que ya está en lugares, los álbumes
         * de ESTOS temas se habilitan ahí también (un admin de Centro, sólo en
         * su Centro). Si la suma otro, no: eso lo decide un admin. Los que ya
         * faltaban (temas que sumó otra persona) no se completan de paso: el
         * admin los ve como faltantes.
         */
        $usuario = $this->usuario($request);
        $sumados = $usuario->esAdmin() ? $habilitar->pistasNuevas($playlist, $pistas, $usuario->lugaresQueAdministra()) : 0;

        $temas = match (true) {
            $cuenta !== null => (array_sum($cuenta) === 1 ? 'Se agregó ' : 'Se agregaron ').self::cuantos($cuenta),
            $n === 1 => 'Se agregó un tema',
            default => "Se agregaron {$n} temas",
        };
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
     * Las pistas que se agregan, en orden, el álbum si vino uno entero, y los
     * ítems si vinieron filas de una playlist (que se copian tal cual, con sus
     * pausas y partes; las pistas son entonces las de esos ítems).
     *
     * @return array{0: list<int>, 1: Album|null, 2: list<PlaylistItem>|null}
     */
    private function queSeAgrega(Request $request): array
    {
        $datos = $request->validate([
            'album' => ['required_without_all:pistas,items', 'nullable', 'integer', 'exists:albums,id'],
            'pistas' => ['required_without_all:album,items', 'nullable', 'array', 'min:1', 'max:'.self::MAXIMO_POR_VEZ],
            'pistas.*' => ['integer', 'exists:pistas,id'],
            'items' => ['required_without_all:album,pistas', 'nullable', 'array', 'min:1', 'max:'.self::MAXIMO_POR_VEZ],
            'items.*' => ['integer', 'exists:playlist_items,id'],
        ]);

        $usuario = $this->usuario($request);

        if (isset($datos['items'])) {
            $items = $this->itemsQueSeCopian($usuario, $datos['items']);
            $pistas = array_values(array_map(
                fn (PlaylistItem $i) => (int) $i->pista_id,
                array_filter($items, fn (PlaylistItem $i) => ! $i->esPausa()),
            ));

            return [$pistas, null, $items];
        }

        if (isset($datos['album'])) {
            $album = Album::query()->visiblesPara($usuario)->findOrFail((int) $datos['album']);
            $pistas = array_values($album->pistas()->pluck('id')->map(fn ($id) => (int) $id)->all());

            if ($pistas === []) {
                throw ValidationException::withMessages(['album' => 'Ese álbum no tiene temas.']);
            }

            return [$pistas, $album, null];
        }

        $pistas = array_values(array_map('intval', $datos['pistas']));

        if (count($this->soloEscuchables($usuario, $pistas)) !== count($pistas)) {
            throw ValidationException::withMessages(['pistas' => 'Alguno de esos temas no está habilitado para vos.']);
        }

        return [$pistas, null, null];
    }

    /**
     * Las filas elegidas de una playlist, en el orden en que vinieron. Tienen
     * que ser de playlists que quien copia ve, y sus temas, escuchables.
     *
     * @param  array<int|string>  $ids
     * @return list<PlaylistItem>
     */
    private function itemsQueSeCopian(User $usuario, array $ids): array
    {
        $ids = array_values(array_map(intval(...), $ids));
        $porId = PlaylistItem::query()->with('playlist')->whereKey($ids)->get()->keyBy('id');
        $items = array_map(fn (int $id) => $porId[$id], $ids);

        foreach ($porId->pluck('playlist')->unique('id') as $origen) {
            $this->soloSiLoPuedeVer($origen->esVisiblePara($usuario));
        }

        $pistas = array_values(array_map(
            fn (PlaylistItem $i) => (int) $i->pista_id,
            array_filter($items, fn (PlaylistItem $i) => ! $i->esPausa()),
        ));

        if (count($this->soloEscuchables($usuario, $pistas)) !== count($pistas)) {
            throw ValidationException::withMessages(['items' => 'Alguno de esos temas no está habilitado para vos.']);
        }

        return $items;
    }

    /**
     * «3 temas y 1 pausa».
     *
     * @param  array{temas: int, pausas: int}  $cuenta
     */
    private static function cuantos(array $cuenta): string
    {
        $partes = [];

        if ($cuenta['temas'] > 0) {
            $partes[] = $cuenta['temas'] === 1 ? 'un tema' : "{$cuenta['temas']} temas";
        }

        if ($cuenta['pausas'] > 0) {
            $partes[] = $cuenta['pausas'] === 1 ? 'una pausa' : "{$cuenta['pausas']} pausas";
        }

        return implode(' y ', $partes);
    }

    /** «un tema», «3 temas». */
    private static function temas(int $n): string
    {
        return $n === 1 ? 'un tema' : "{$n} temas";
    }

    /** «1:30», «12:05», «1:02:00». */
    private static function tiempo(int $segundos): string
    {
        $h = intdiv($segundos, 3600);
        $m = intdiv($segundos % 3600, 60);
        $s = str_pad((string) ($segundos % 60), 2, '0', STR_PAD_LEFT);

        return $h > 0 ? $h.':'.str_pad((string) $m, 2, '0', STR_PAD_LEFT).":{$s}" : "{$m}:{$s}";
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

        $playlist->cambiar(
            $this->usuario($request),
            'Agregó una pausa de '.self::tiempo((int) $datos['segundos']),
            fn () => $playlist->agregarPausa((int) $datos['segundos'], $despuesDe, self::nota($datos)),
        );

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

        $playlist->cambiar($this->usuario($request), 'Cambió una pausa (ahora de '.self::tiempo((int) $datos['segundos']).')', function () use ($item, $playlist, $datos) {
            $item->update(['pausa_seg' => (int) $datos['segundos'], 'pausa_nota' => self::nota($datos)]);
            $playlist->touch();
        });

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

        $playlist->cambiar(
            $this->usuario($request),
            "Dividió «{$item->pista->titulo}» en el ".self::tiempo($en),
            fn () => $playlist->dividir($item, $en),
        );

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

        $que = "Cambió el tramo de «{$item->pista->titulo}» (".self::tiempo((int) $datos['desde']).' a '.self::tiempo((int) $datos['hasta']).')';

        $playlist->cambiar($this->usuario($request), $que, function () use ($item, $playlist, $datos, $total) {
            $item->update([
                'desde_seg' => (int) $datos['desde'] === 0 ? null : (int) $datos['desde'],
                'hasta_seg' => (int) $datos['hasta'] === $total ? null : (int) $datos['hasta'],
            ]);
            $playlist->touch();
        });

        return back();
    }

    /** Une una parte con la que la continúa en el archivo. */
    public function unir(Request $request, Playlist $playlist, PlaylistItem $item): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);
        abort_if($item->esPausa(), 404);

        $continuacion = $playlist->continuacionDe($item);
        abort_if($continuacion === null, 422, 'Esta parte no tiene otra que la continúe.');

        $item->loadMissing('pista');
        $playlist->cambiar(
            $this->usuario($request),
            "Unió dos partes de «{$item->pista?->titulo}»",
            fn () => $playlist->unir($item, $continuacion),
        );

        return back();
    }

    public function quitar(Request $request, Playlist $playlist, PlaylistItem $item): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $item->loadMissing('pista');
        $que = $item->esPausa() ? 'Quitó una pausa de '.self::tiempo((int) $item->pausa_seg) : "Quitó «{$item->pista?->titulo}»";

        $playlist->cambiar($this->usuario($request), $que, function () use ($item, $playlist) {
            $item->delete();
            $playlist->touch();
        });

        return back();
    }

    /**
     * El orden nuevo: todos los ítems y todos los bloques, en el orden de la
     * pantalla, cada uno con el bloque donde quedó (ver Playlist::reordenar()).
     * Si falta o sobra alguno (alguien la editó en otra pestaña), se rechaza y
     * la pantalla se vuelve a cargar con lo que hay.
     */
    public function ordenar(Request $request, Playlist $playlist): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $datos = $request->validate([
            'orden' => ['required', 'array'],
            'orden.*.tipo' => ['required', 'in:item,bloque'],
            'orden.*.id' => ['required', 'integer'],
            'orden.*.en' => ['nullable', 'integer'],
        ]);

        $entradas = array_values(array_map(fn (array $e) => [
            'tipo' => (string) $e['tipo'],
            'id' => (int) $e['id'],
            'en' => isset($e['en']) ? (int) $e['en'] : null,
        ], $datos['orden']));

        $bien = $playlist->cambiar($this->usuario($request), 'Cambió el orden', fn () => $playlist->reordenar($entradas));

        if (! $bien) {
            throw ValidationException::withMessages([
                'orden' => 'La playlist cambió mientras la ordenabas. Volvé a intentarlo.',
            ]);
        }

        return back();
    }

    /**
     * Inserta una copia de un grupo al final, en un bloque con su nombre. Se
     * puede insertar en una playlist o en otro grupo (quedan anidados), pero
     * no en sí mismo.
     */
    public function insertarGrupo(Request $request, Playlist $playlist, Habilitar $habilitar): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);
        $usuario = $this->usuario($request);

        $id = (int) $request->validate(['grupo' => ['required', 'integer']])['grupo'];
        $grupo = Playlist::query()->visiblesPara($usuario)->where('es_grupo', true)->find($id);

        if ($grupo === null) {
            throw ValidationException::withMessages(['grupo' => 'Ese grupo no existe o no lo ves.']);
        }

        if ($grupo->id === $playlist->id) {
            throw ValidationException::withMessages(['grupo' => 'Un grupo no se puede insertar en sí mismo.']);
        }

        $items = $grupo->items()->get();

        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['grupo' => "El grupo «{$grupo->nombre}» está vacío."]);
        }

        $pistas = array_values($items->whereNotNull('pista_id')->map(fn (PlaylistItem $i) => (int) $i->pista_id)->all());

        if (count($this->soloEscuchables($usuario, $pistas)) !== count($pistas)) {
            throw ValidationException::withMessages(['grupo' => 'Alguno de los temas del grupo no está habilitado para vos.']);
        }

        $cuenta = $playlist->cambiar($usuario, "Insertó el grupo «{$grupo->nombre}»", fn () => $playlist->insertarGrupo($grupo));

        // Como al agregar temas: si lo inserta un admin, los álbumes se habilitan donde está la playlist.
        $sumados = $usuario->esAdmin() ? $habilitar->pistasNuevas($playlist, $pistas, $usuario->lugaresQueAdministra()) : 0;
        $tambien = $sumados > 0 ? ' Sus álbumes se habilitaron en los lugares de la playlist.' : '';

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se insertó «{$grupo->nombre}» (".self::cuantos($cuenta).") en «{$playlist->nombre}».{$tambien}"]);

        return back();
    }

    /** Desagrupar: el bloque se va y lo que tenía queda en su lugar, suelto. */
    public function desagrupar(Request $request, Playlist $playlist, PlaylistBloque $bloque): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $playlist->cambiar($this->usuario($request), "Desagrupó «{$bloque->nombre}»", fn () => $playlist->desagrupar($bloque));

        return back();
    }

    /** Quita un bloque entero, con todo lo que tiene adentro. */
    public function quitarBloque(Request $request, Playlist $playlist, PlaylistBloque $bloque): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $playlist);

        $playlist->cambiar($this->usuario($request), "Quitó el bloque «{$bloque->nombre}»", fn () => $playlist->quitarBloque($bloque));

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

    /**
     * El checkbox del encabezado: todos marcados o todos desmarcados. Con
     * `items` (el checkbox de un bloque), sólo esos.
     */
    public function marcarTodos(Request $request, Playlist $playlist): JsonResponse
    {
        $this->soloSiLoPuedeVer($playlist->esVisiblePara($this->usuario($request)));

        $datos = $request->validate([
            'marcada' => ['required', 'boolean'],
            'items' => ['nullable', 'array'],
            'items.*' => ['integer'],
        ]);
        $marcada = (bool) $datos['marcada'];

        $items = $playlist->items();
        if (isset($datos['items'])) {
            $items->whereKey(array_map(intval(...), $datos['items']));
        }

        $this->marcarPara($request, array_values(array_map('intval', $items->pluck('id')->all())), $marcada);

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
