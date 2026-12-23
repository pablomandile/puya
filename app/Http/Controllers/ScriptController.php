<?php

namespace App\Http\Controllers;

use App\Catalogo\FilaDePista;
use App\Lugares\LugaresDeItem;
use App\Models\Actividad;
use App\Models\Album;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\ScriptBloque;
use App\Models\ScriptLinea;
use App\Scripts\CopiarPlaylist;
use App\Scripts\ScriptEnTexto;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

/**
 * Los scripts: playlists copiadas en texto, con un comentario por tema y
 * notas, para imprimir o mandar en PDF.
 *
 * Los arma cualquiera, a partir de las playlists que ve. Los ven su dueño, los
 * admins y los lugares donde un admin lo habilitó; los cambia su dueño, un
 * admin o un editor que lo ve (ver ScriptPolicy).
 */
class ScriptController extends Controller
{
    /** Lo que ve un coordinador o un editor al crear un script que nadie más ve todavía. */
    public const AVISO_PRIVADO = 'Lo ven solo vos y el superadmin. Para que lo vean en un lugar, pedile a un admin que lo habilite.';

    public function show(Request $request, Script $script): Response
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($script->esVisiblePara($usuario));

        $script->load(['user:id,name', 'bloques.lineas.pista.album']);

        // Sólo suenan los temas de álbumes habilitados para quien lo mira.
        $escuchables = Album::query()
            ->visiblesPara($usuario)
            ->whereIn('id', $script->bloques->flatMap(fn (ScriptBloque $b) => $b->lineas->pluck('pista.album_id'))->filter()->unique()->values())
            ->pluck('id')
            ->flip();

        $numeros = $script->bloques->mapWithKeys(fn (ScriptBloque $b) => [$b->id => $b->numeros()]);

        $bloques = $script->bloques->map(fn (ScriptBloque $b) => [
            'id' => $b->id,
            'titulo' => $b->titulo,
            'playlistId' => $b->playlist_id,
            'duracion' => (int) $b->lineas->sum('duracion_seg'),
            'temas' => $b->temas(),
            'lineas' => $b->lineas->map(fn (ScriptLinea $l) => [
                'id' => $l->id,
                // Las pausas no llevan número.
                'numero' => $numeros[$b->id][$l->id] ?? null,
                'esPausa' => $l->es_pausa,
                'titulo' => $l->titulo,
                'interprete' => $l->interprete,
                'album' => $l->album,
                'duracion' => $l->duracion_seg,
                // Si es una parte de un tema: «12:30–20:40».
                'tramo' => $l->tramo(),
                'comentario' => $l->comentario,
                // Para escucharla desde el script, si sigue en el catálogo. Una
                // parte suena sólo en su tramo.
                'fila' => $l->pista && isset($escuchables[$l->pista->album_id]) ? [
                    ...FilaDePista::de($l->pista),
                    ...($l->tramo() === null ? [] : [
                        'desde' => $l->desde_seg,
                        'hasta' => $l->hasta_seg,
                        'duracion' => $l->duracion_seg,
                    ]),
                ] : null,
            ]),
        ]);

        return Inertia::render('scripts/Show', [
            'script' => [
                'id' => $script->id,
                'nombre' => $script->nombre,
                'notasInicio' => $script->notas_inicio,
                'notasFin' => $script->notas_fin,
                'autor' => $script->user->name,
                'actualizado' => $script->updated_at?->toIso8601String(),
                'editable' => $script->laPuedeEditar($usuario),
                'mio' => $script->user_id === $usuario->id,
                'duracionTotal' => (int) $bloques->sum('duracion'),
                'temas' => (int) $bloques->sum('temas'),
            ],
            'bloques' => $bloques,
            'lugares' => fn () => LugaresDeItem::de($script, $usuario),
        ]);
    }

    /**
     * Crea un script. Con `playlist_id` («Armar script» desde una playlist)
     * nace con el nombre de la playlist y ella copiada como primer bloque.
     */
    public function store(Request $request, CopiarPlaylist $copiar): RedirectResponse
    {
        $datos = $request->validate([
            'playlist_id' => ['nullable', 'integer', 'exists:playlists,id'],
            'nombre' => ['required_without:playlist_id', 'nullable', 'string', 'max:150'],
        ]);

        $usuario = $this->usuario($request);
        $playlist = isset($datos['playlist_id'])
            ? Playlist::query()->visiblesPara($usuario)->findOrFail((int) $datos['playlist_id'])
            : null;

        $script = Script::query()->create([
            'user_id' => $usuario->id,
            'nombre' => $datos['nombre'] ?? $playlist?->nombre,
        ]);

        if ($playlist !== null) {
            $copiar($script, $playlist);
        }

        Actividad::registrar($usuario, $script, $playlist !== null ? "Armó el script desde la playlist «{$playlist->nombre}»" : 'Creó el script');

        $privado = $usuario->esAdmin() ? '' : ' '.self::AVISO_PRIVADO;

        Inertia::flash('toast', ['type' => 'success', 'message' => ($playlist !== null
            ? "Se armó el script «{$script->nombre}»."
            : "Se creó el script «{$script->nombre}».").$privado]);

        return redirect()->route('scripts.show', $script);
    }

    /**
     * El nombre y las notas. Responde JSON a quien lo pide así (el guardado
     * automático de las notas) y redirige al resto (renombrar).
     */
    public function update(Request $request, Script $script): RedirectResponse|JsonResponse
    {
        $this->soloQuienLoEdita($request, $script);

        $datos = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:150'],
            'notas_inicio' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'notas_fin' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ]);

        $usuario = $this->usuario($request);
        if (isset($datos['nombre']) && $datos['nombre'] !== $script->nombre) {
            Actividad::registrar($usuario, $script, "Le cambió el nombre (era «{$script->nombre}»)");
        }
        if (array_key_exists('notas_inicio', $datos) || array_key_exists('notas_fin', $datos)) {
            Actividad::registrarSinRepetir($usuario, $script, 'Editó las notas');
        }

        $script->update($datos);

        if ($request->expectsJson()) {
            return response()->json(['guardado' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó el script.']);

        return back();
    }

    public function destroy(Request $request, Script $script): RedirectResponse
    {
        $this->soloQuienLoEdita($request, $script);

        Actividad::registrar($this->usuario($request), $script, 'Borró el script');
        $script->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se borró el script «{$script->nombre}»."]);

        return redirect()->route('inicio');
    }

    /** Soltar una playlist sobre el script: se copia al final, con su título. */
    public function agregarPlaylist(Request $request, Script $script, CopiarPlaylist $copiar): RedirectResponse
    {
        $datos = $request->validate([
            'playlist_id' => ['required', 'integer', 'exists:playlists,id'],
        ]);

        $this->soloQuienLoEdita($request, $script);

        $playlist = Playlist::query()->visiblesPara($this->usuario($request))->findOrFail((int) $datos['playlist_id']);
        $bloque = $copiar($script, $playlist);
        $n = $bloque->lineas()->count();
        Actividad::registrar($this->usuario($request), $script, "Le agregó la playlist «{$playlist->nombre}»");

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se agregó «{$playlist->nombre}» ({$n} ".($n === 1 ? 'tema' : 'temas').") a «{$script->nombre}»."]);

        return back();
    }

    public function quitarBloque(Request $request, Script $script, ScriptBloque $bloque): RedirectResponse
    {
        $this->soloQuienLoEdita($request, $script);

        Actividad::registrar($this->usuario($request), $script, "Quitó el bloque «{$bloque->titulo}»");
        $bloque->delete();
        $script->touch();

        return back();
    }

    /** El comentario de un tema. JSON: lo guarda la pantalla sola mientras se escribe. */
    public function comentar(Request $request, Script $script, ScriptLinea $linea): JsonResponse
    {
        $this->soloQuienLoEdita($request, $script);

        $datos = $request->validate(['comentario' => ['nullable', 'string', 'max:5000']]);

        $linea->update(['comentario' => filled($datos['comentario'] ?? null) ? $datos['comentario'] : null]);
        Actividad::registrarSinRepetir($this->usuario($request), $script, 'Editó los comentarios');
        $script->touch();

        return response()->json(['guardado' => true]);
    }

    public function texto(Request $request, Script $script): RespuestaHttp
    {
        $this->soloSiLoPuedeVer($script->esVisiblePara($this->usuario($request)));

        return response(ScriptEnTexto::de($script), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => $this->adjunto($script->nombreDeArchivo('txt')),
        ]);
    }

    /**
     * El PDF, con dompdf: PHP puro, anda en el hosting compartido (que no tiene
     * Chrome). La fuente es DejaVu Sans, que trae acentos y eñes.
     */
    public function pdf(Request $request, Script $script): RespuestaHttp
    {
        $this->soloSiLoPuedeVer($script->esVisiblePara($this->usuario($request)));

        $script->load(['user:id,name', 'bloques.lineas']);

        $pdf = Pdf::loadView('pdf.script', [
            'script' => $script,
            'logo' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('img/logo-256.png'))),
        ])->setPaper('a4')->setOption([
            'defaultFont' => 'DejaVu Sans',
            // Sólo los caracteres que se usan: con la fuente entera, una hoja pesaba 1,3 MB.
            'isFontSubsettingEnabled' => true,
        ]);

        // «Página N de M» al pie: el total recién se sabe después de armarlo.
        $dompdf = $pdf->getDomPDF();
        $dompdf->render();
        $lienzo = $dompdf->getCanvas();
        $lienzo->page_text(
            $lienzo->get_width() - 120,
            $lienzo->get_height() - 32,
            'Página {PAGE_NUM} de {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('DejaVu Sans'),
            8,
            [0.45, 0.45, 0.45],
        );

        return response((string) $dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $this->adjunto($script->nombreDeArchivo('pdf')),
        ]);
    }

    private function soloQuienLoEdita(Request $request, Script $script): void
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($script->esVisiblePara($usuario));

        abort_unless($script->laPuedeEditar($usuario), 403, 'Este script lo edita su dueño, un admin o un editor.');
    }

    private function adjunto(string $nombre): string
    {
        $ascii = (string) preg_replace('/[^\x20-\x7e]/', '_', $nombre);

        return 'attachment; filename="'.str_replace('"', '', $ascii).'"; filename*=UTF-8\'\''.rawurlencode($nombre);
    }
}
