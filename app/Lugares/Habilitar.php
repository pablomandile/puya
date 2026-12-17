<?php

namespace App\Lugares;

use App\Models\Album;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Script;
use App\Models\ScriptLinea;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Qué se ve en cada lugar.
 *
 * Habilitar una playlist o un script en un lugar habilita ahí también los
 * álbumes de sus temas: si no, quien los abre no podría escucharlos. Al revés
 * no: sacarlos de un lugar no saca los álbumes, que pueden estar habilitados
 * por otro motivo.
 */
class Habilitar
{
    /** @param  list<int>  $lugares */
    public function album(Album $album, array $lugares): void
    {
        $album->lugares()->sync($lugares);
    }

    /**
     * @param  list<int>  $lugares
     * @return int cuántos álbumes se sumaron a algún lugar
     */
    public function playlist(Playlist $playlist, array $lugares): int
    {
        return DB::transaction(function () use ($playlist, $lugares) {
            $playlist->lugares()->sync($lugares);

            return $this->sumarAlbumes($this->albumesDePlaylist($playlist), $lugares);
        });
    }

    /**
     * @param  list<int>  $lugares
     * @return int cuántos álbumes se sumaron a algún lugar
     */
    public function script(Script $script, array $lugares): int
    {
        return DB::transaction(function () use ($script, $lugares) {
            $script->lugares()->sync($lugares);

            return $this->sumarAlbumes($this->albumesDeScript($script), $lugares);
        });
    }

    /**
     * Desde la página de un lugar: las playlists que ve, con los álbumes de
     * todas ellas.
     *
     * @param  list<int>  $playlists
     */
    public function playlistsDeLugar(Lugar $lugar, array $playlists): int
    {
        return DB::transaction(function () use ($lugar, $playlists) {
            $lugar->playlists()->sync($playlists);

            $albumes = [];
            foreach (Playlist::query()->whereIn('id', $playlists)->get() as $playlist) {
                $albumes = [...$albumes, ...$this->albumesDePlaylist($playlist)];
            }

            return $this->sumarAlbumes(array_values(array_unique($albumes)), [$lugar->id]);
        });
    }

    /**
     * @param  list<int>  $scripts
     */
    public function scriptsDeLugar(Lugar $lugar, array $scripts): int
    {
        return DB::transaction(function () use ($lugar, $scripts) {
            $lugar->scripts()->sync($scripts);

            $albumes = [];
            foreach (Script::query()->whereIn('id', $scripts)->get() as $script) {
                $albumes = [...$albumes, ...$this->albumesDeScript($script)];
            }

            return $this->sumarAlbumes(array_values(array_unique($albumes)), [$lugar->id]);
        });
    }

    /**
     * Los temas que se sumaron después de habilitarla: sus álbumes, a los
     * lugares donde ya está.
     */
    public function completar(Playlist|Script $item): int
    {
        $albumes = $item instanceof Playlist ? $this->albumesDePlaylist($item) : $this->albumesDeScript($item);

        return $this->sumarAlbumes($albumes, $this->lugaresDe($item));
    }

    /**
     * Cuántos de sus álbumes faltan en alguno de sus lugares: temas que alguien
     * de ahí no puede escuchar.
     */
    public function faltantes(Playlist|Script $item): int
    {
        $albumes = $item instanceof Playlist ? $this->albumesDePlaylist($item) : $this->albumesDeScript($item);

        return count($this->paresQueFaltan($albumes, $this->lugaresDe($item)));
    }

    /** @return list<int> */
    private function lugaresDe(Playlist|Script $item): array
    {
        return array_values(array_map(intval(...), $item->lugares()->pluck('lugares.id')->all()));
    }

    /** @return list<int> */
    public function albumesDePlaylist(Playlist $playlist): array
    {
        return $this->albumesDePistas(
            PlaylistItem::query()->where('playlist_id', $playlist->id)->whereNotNull('pista_id')->select('pista_id'),
        );
    }

    /** @return list<int> */
    public function albumesDeScript(Script $script): array
    {
        return $this->albumesDePistas(
            ScriptLinea::query()
                ->join('script_bloques', 'script_bloques.id', '=', 'script_lineas.bloque_id')
                ->where('script_bloques.script_id', $script->id)
                ->whereNotNull('script_lineas.pista_id')
                ->select('script_lineas.pista_id'),
        );
    }

    /**
     * @param  Builder<PlaylistItem>|Builder<ScriptLinea>  $pistas
     * @return list<int>
     */
    private function albumesDePistas($pistas): array
    {
        return array_values(array_map(intval(...), Pista::query()
            ->whereIn('id', $pistas)
            ->distinct()
            ->pluck('album_id')
            ->all()));
    }

    /**
     * @param  list<int>  $albumes
     * @param  list<int>  $lugares
     * @return int cuántos álbumes distintos ganaron algún lugar
     */
    private function sumarAlbumes(array $albumes, array $lugares): int
    {
        $faltan = $this->paresQueFaltan($albumes, $lugares);

        if ($faltan === []) {
            return 0;
        }

        DB::table('album_lugar')->insertOrIgnore($faltan);

        return count(array_unique(array_column($faltan, 'album_id')));
    }

    /**
     * @param  list<int>  $albumes
     * @param  list<int>  $lugares
     * @return list<array{album_id: int, lugar_id: int}>
     */
    private function paresQueFaltan(array $albumes, array $lugares): array
    {
        if ($albumes === [] || $lugares === []) {
            return [];
        }

        $ya = DB::table('album_lugar')
            ->whereIn('album_id', $albumes)
            ->whereIn('lugar_id', $lugares)
            ->get(['album_id', 'lugar_id'])
            ->map(fn ($f) => $f->album_id.'-'.$f->lugar_id)
            ->flip();

        $faltan = [];

        foreach ($albumes as $album) {
            foreach ($lugares as $lugar) {
                if (! $ya->has($album.'-'.$lugar)) {
                    $faltan[] = ['album_id' => $album, 'lugar_id' => $lugar];
                }
            }
        }

        return $faltan;
    }
}
