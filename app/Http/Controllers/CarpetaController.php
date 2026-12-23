<?php

namespace App\Http\Controllers;

use App\Lugares\Habilitar;
use App\Lugares\LugaresDeItem;
use App\Models\Actividad;
use App\Models\Carpeta;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Carpetas de playlists: «Retiro de enero» con sus sesiones adentro.
 *
 * Las arma cualquiera, como una playlist; las edita su dueño, un editor que
 * la ve o un admin. Mover una playlist exige poder editar las dos cosas: la
 * playlist y la carpeta.
 */
class CarpetaController extends Controller
{
    public function show(Request $request, Carpeta $carpeta): Response
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($carpeta->esVisiblePara($usuario));

        $carpeta->load('user:id,name');

        $playlists = $carpeta->playlistsEnOrden()->load('items.pista');

        return Inertia::render('carpetas/Show', [
            'carpeta' => [
                'id' => $carpeta->id,
                'nombre' => $carpeta->nombre,
                'autor' => $carpeta->user->name,
                'mia' => $carpeta->user_id === $usuario->id,
                'editable' => $carpeta->laPuedeEditar($usuario),
            ],
            // No se llama «playlists»: pisaría el prop compartido de la barra lateral.
            'adentro' => $playlists->map(fn (Playlist $p) => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'temas' => $p->items->filter(fn (PlaylistItem $i) => ! $i->esPausa())->count(),
                'duracion' => (int) $p->items->sum(fn (PlaylistItem $i) => $i->duracion()),
                'editable' => $p->laPuedeEditar($usuario),
            ])->values(),
            // Para «Agregar una playlist»: las sueltas que puedo mover.
            'paraAgregar' => fn () => $carpeta->laPuedeEditar($usuario)
                ? Playlist::query()
                    ->visiblesPara($usuario)
                    ->whereNull('carpeta_id')
                    ->get()
                    ->filter(fn (Playlist $p) => $p->laPuedeEditar($usuario))
                    ->sortBy(fn (Playlist $p) => mb_strtolower($p->nombre), SORT_NATURAL)
                    ->map(fn (Playlist $p) => ['id' => $p->id, 'nombre' => $p->nombre])
                    ->values()
                : [],
            'lugares' => fn () => LugaresDeItem::de($carpeta, $usuario),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
        ]);

        $usuario = $this->usuario($request);
        $carpeta = $usuario->carpetas()->create(['nombre' => $datos['nombre']]);
        Actividad::registrar($usuario, $carpeta, 'Creó la carpeta');

        $privada = $usuario->esAdmin() ? '' : ' La ven solo vos y el superadmin, hasta que un admin la habilite.';
        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó la carpeta «{$carpeta->nombre}».".$privada]);

        return redirect()->route('carpetas.show', $carpeta);
    }

    public function update(Request $request, Carpeta $carpeta): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $carpeta);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
        ]);

        if ($datos['nombre'] !== $carpeta->nombre) {
            Actividad::registrar($this->usuario($request), $carpeta, "Le cambió el nombre a «{$datos['nombre']}»");
        }

        $carpeta->update($datos);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó la carpeta.']);

        return back();
    }

    public function destroy(Request $request, Carpeta $carpeta): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $carpeta);

        $n = $carpeta->playlists()->count();
        Actividad::registrar($this->usuario($request), $carpeta, $n === 0 ? 'Borró la carpeta' : "Borró la carpeta (sus {$n} playlists quedaron sueltas)");
        $carpeta->delete();

        $quedan = match ($n) {
            0 => '',
            1 => ' Su playlist quedó suelta.',
            default => " Sus {$n} playlists quedaron sueltas.",
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se borró la carpeta «{$carpeta->nombre}».{$quedan}"]);

        return redirect()->route('inicio');
    }

    /** Mete una playlist (suelta, o de otra carpeta) en esta. */
    public function ponerPlaylist(Request $request, Carpeta $carpeta, Habilitar $habilitar): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $carpeta);

        $datos = $request->validate([
            'playlist_id' => ['required', 'integer', 'exists:playlists,id'],
        ]);

        $usuario = $this->usuario($request);
        $playlist = Playlist::query()->visiblesPara($usuario)->findOrFail((int) $datos['playlist_id']);

        if (! $playlist->laPuedeEditar($usuario)) {
            throw ValidationException::withMessages(['playlist_id' => 'Esa playlist la mueve su dueño, un admin o un editor.']);
        }

        if ($playlist->carpeta_id === $carpeta->id) {
            return back();
        }

        $sumados = $habilitar->ponerEnCarpeta($playlist, $carpeta, soloEn: $usuario->lugaresQueAdministra());
        Actividad::registrar($usuario, $playlist, "La puso en la carpeta «{$carpeta->nombre}»");

        $tambien = match ($sumados) {
            0 => '',
            1 => ' Su álbum se habilitó en los lugares de la carpeta.',
            default => " Sus {$sumados} álbumes se habilitaron en los lugares de la carpeta.",
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => "«{$playlist->nombre}» está ahora en «{$carpeta->nombre}».{$tambien}"]);

        return back();
    }

    /** La saca de la carpeta: queda suelta y privada hasta que un admin la habilite. */
    public function sacarPlaylist(Request $request, Carpeta $carpeta, Playlist $playlist, Habilitar $habilitar): RedirectResponse
    {
        $this->soloQuienLaEdita($request, $carpeta);
        abort_unless($playlist->laPuedeEditar($this->usuario($request)), 403);

        $habilitar->sacarDeCarpeta($playlist);
        Actividad::registrar($this->usuario($request), $playlist, "La sacó de la carpeta «{$carpeta->nombre}»");

        Inertia::flash('toast', ['type' => 'success', 'message' => "«{$playlist->nombre}» salió de «{$carpeta->nombre}». La ven solo su dueño y el superadmin, hasta que un admin la habilite."]);

        return back();
    }

    private function soloQuienLaEdita(Request $request, Carpeta $carpeta): void
    {
        $usuario = $this->usuario($request);
        $this->soloSiLoPuedeVer($carpeta->esVisiblePara($usuario));

        abort_unless($carpeta->laPuedeEditar($usuario), 403, 'Esta carpeta la edita su dueño, un admin o un editor.');
    }
}
