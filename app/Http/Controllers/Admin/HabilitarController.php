<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Lugares\Habilitar;
use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Lugar;
use App\Models\Playlist;
use App\Models\Script;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * El botón «Lugares» de un álbum, una playlist, una carpeta o un script: en qué lugares se ve.
 */
class HabilitarController extends Controller
{
    public function __construct(private readonly Habilitar $habilitar) {}

    public function album(Request $request, Album $album): RedirectResponse
    {
        $lugares = $this->lugares($request);
        $this->habilitar->album($album, $lugares);

        return $this->listo($this->textoDeLugares('El álbum', $lugares));
    }

    public function playlist(Request $request, Playlist $playlist): RedirectResponse
    {
        // Adentro de una carpeta se ve donde se ve la carpeta.
        abort_if($playlist->carpeta_id !== null, 422, 'Esa playlist está en una carpeta: se habilita la carpeta.');

        $lugares = $this->lugares($request);
        $sumados = $this->habilitar->playlist($playlist, $lugares);

        return $this->listo($this->textoDeLugares('La playlist', $lugares).$this->textoDeSumados($sumados));
    }

    public function script(Request $request, Script $script): RedirectResponse
    {
        $lugares = $this->lugares($request);
        $sumados = $this->habilitar->script($script, $lugares);

        return $this->listo($this->textoDeLugares('El script', $lugares).$this->textoDeSumados($sumados));
    }

    public function carpeta(Request $request, Carpeta $carpeta): RedirectResponse
    {
        $lugares = $this->lugares($request);
        $sumados = $this->habilitar->carpeta($carpeta, $lugares);

        return $this->listo($this->textoDeLugares('La carpeta', $lugares).$this->textoDeSumados($sumados));
    }

    public function completarCarpeta(Carpeta $carpeta): RedirectResponse
    {
        return $this->listo('Listo.'.$this->textoDeSumados($this->habilitar->completar($carpeta)));
    }

    public function completarPlaylist(Playlist $playlist): RedirectResponse
    {
        return $this->listo('Listo.'.$this->textoDeSumados($this->habilitar->completar($playlist)));
    }

    public function completarScript(Script $script): RedirectResponse
    {
        return $this->listo('Listo.'.$this->textoDeSumados($this->habilitar->completar($script)));
    }

    /** @return list<int> */
    private function lugares(Request $request): array
    {
        $datos = $request->validate([
            'lugares' => ['present', 'array'],
            'lugares.*' => ['integer', Rule::exists(Lugar::class, 'id')],
        ]);

        return array_values(array_unique(array_map(intval(...), $datos['lugares'])));
    }

    /** @param  list<int>  $lugares */
    private function textoDeLugares(string $que, array $lugares): string
    {
        $cuantos = count($lugares);

        return match ($cuantos) {
            0 => "{$que} ya no se ve en ningún lugar.",
            1 => "{$que} se ve en 1 lugar.",
            default => "{$que} se ve en {$cuantos} lugares.",
        };
    }

    private function textoDeSumados(int $sumados): string
    {
        return match ($sumados) {
            0 => '',
            1 => ' También se habilitó 1 álbum de sus temas.',
            default => " También se habilitaron {$sumados} álbumes de sus temas.",
        };
    }

    private function listo(string $mensaje): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }
}
