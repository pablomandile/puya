<?php

namespace App\Http\Controllers;

use App\Catalogo\FilaDePista;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\ScriptBloque;
use App\Models\ScriptLinea;
use App\Models\User;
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
 * Los ve y los descarga cualquier aprobado. Crearlos y cambiarlos es de los
 * editores y los admins (middleware `editor`), cualquiera de ellos sobre
 * cualquier script.
 */
class ScriptController extends Controller
{
    public function show(Request $request, Script $script): Response
    {
        /** @var User $usuario */
        $usuario = $request->user();

        $script->load(['user:id,name', 'bloques.lineas.pista.album']);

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
                'comentario' => $l->comentario,
                // Para escucharla desde el script, si sigue en el catálogo.
                'fila' => $l->pista ? FilaDePista::de($l->pista) : null,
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
                'editable' => $usuario->esEditor(),
                'duracionTotal' => (int) $bloques->sum('duracion'),
                'temas' => (int) $bloques->sum('temas'),
            ],
            'bloques' => $bloques,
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

        /** @var User $usuario */
        $usuario = $request->user();
        $playlist = isset($datos['playlist_id']) ? Playlist::query()->findOrFail((int) $datos['playlist_id']) : null;

        $script = Script::query()->create([
            'user_id' => $usuario->id,
            'nombre' => $datos['nombre'] ?? $playlist?->nombre,
        ]);

        if ($playlist !== null) {
            $copiar($script, $playlist);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $playlist !== null
            ? "Se armó el script «{$script->nombre}»."
            : "Se creó el script «{$script->nombre}»."]);

        return redirect()->route('scripts.show', $script);
    }

    /**
     * El nombre y las notas. Responde JSON a quien lo pide así (el guardado
     * automático de las notas) y redirige al resto (renombrar).
     */
    public function update(Request $request, Script $script): RedirectResponse|JsonResponse
    {
        $script->update($request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:150'],
            'notas_inicio' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'notas_fin' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ]));

        if ($request->expectsJson()) {
            return response()->json(['guardado' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó el script.']);

        return back();
    }

    public function destroy(Script $script): RedirectResponse
    {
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

        $playlist = Playlist::query()->findOrFail((int) $datos['playlist_id']);
        $bloque = $copiar($script, $playlist);
        $n = $bloque->lineas()->count();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se agregó «{$playlist->nombre}» ({$n} ".($n === 1 ? 'tema' : 'temas').") a «{$script->nombre}»."]);

        return back();
    }

    public function quitarBloque(Script $script, ScriptBloque $bloque): RedirectResponse
    {
        $bloque->delete();
        $script->touch();

        return back();
    }

    /** El comentario de un tema. JSON: lo guarda la pantalla sola mientras se escribe. */
    public function comentar(Request $request, Script $script, ScriptLinea $linea): JsonResponse
    {
        $datos = $request->validate(['comentario' => ['nullable', 'string', 'max:5000']]);

        $linea->update(['comentario' => filled($datos['comentario'] ?? null) ? $datos['comentario'] : null]);
        $script->touch();

        return response()->json(['guardado' => true]);
    }

    public function texto(Script $script): RespuestaHttp
    {
        return response(ScriptEnTexto::de($script), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => $this->adjunto($script->nombreDeArchivo('txt')),
        ]);
    }

    /**
     * El PDF, con dompdf: PHP puro, anda en el hosting compartido (que no tiene
     * Chrome). La fuente es DejaVu Sans, que trae acentos y eñes.
     */
    public function pdf(Script $script): RespuestaHttp
    {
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

    private function adjunto(string $nombre): string
    {
        $ascii = (string) preg_replace('/[^\x20-\x7e]/', '_', $nombre);

        return 'attachment; filename="'.str_replace('"', '', $ascii).'"; filename*=UTF-8\'\''.rawurlencode($nombre);
    }
}
