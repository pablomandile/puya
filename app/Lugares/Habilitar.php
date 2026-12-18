<?php

namespace App\Lugares;

use App\Models\Album;
use App\Models\Carpeta;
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
 *
 * La cascada sólo corre sobre lo que se acaba de sumar (un lugar nuevo, una
 * playlist nueva en un lugar, los temas recién agregados). Lo que ya faltaba
 * —por ejemplo, temas que sumó un editor de otro lugar— no se completa solo
 * con cualquier guardado de rutina: el admin lo ve como «álbumes faltantes» y
 * lo completa a propósito (completar()). Si no, un editor podría hacer que un
 * álbum aparezca en un lugar sin que nadie lo decida.
 *
 * Donde la cascada recibe $soloEn, son los lugares que administra quien la
 * dispara (User::lugaresQueAdministra()): null, todos (el superadmin); si no,
 * sólo esos. Un admin de Centro no habilita nada en otro lugar.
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
            $nuevos = $this->agregados($playlist->lugares()->sync($lugares));

            return $this->sumarAlbumes($this->albumesDePlaylist($playlist), $nuevos);
        });
    }

    /**
     * @param  list<int>  $lugares
     * @return int cuántos álbumes se sumaron a algún lugar
     */
    public function script(Script $script, array $lugares): int
    {
        return DB::transaction(function () use ($script, $lugares) {
            $nuevos = $this->agregados($script->lugares()->sync($lugares));

            return $this->sumarAlbumes($this->albumesDeScript($script), $nuevos);
        });
    }

    /**
     * @param  list<int>  $lugares
     * @return int cuántos álbumes se sumaron a algún lugar
     */
    public function carpeta(Carpeta $carpeta, array $lugares): int
    {
        return DB::transaction(function () use ($carpeta, $lugares) {
            $nuevos = $this->agregados($carpeta->lugares()->sync($lugares));

            return $this->sumarAlbumes($this->albumesDeCarpeta($carpeta), $nuevos);
        });
    }

    /**
     * Desde la página de un lugar: las carpetas que ve, con los álbumes de
     * todo lo de adentro (sólo de las que se acaban de tildar).
     *
     * @param  list<int>  $carpetas
     */
    public function carpetasDeLugar(Lugar $lugar, array $carpetas): int
    {
        return DB::transaction(function () use ($lugar, $carpetas) {
            $nuevas = $this->agregados($lugar->carpetas()->sync($carpetas));

            $albumes = [];
            foreach (Carpeta::query()->whereIn('id', $nuevas)->get() as $carpeta) {
                $albumes = [...$albumes, ...$this->albumesDeCarpeta($carpeta)];
            }

            return $this->sumarAlbumes(array_values(array_unique($albumes)), [$lugar->id]);
        });
    }

    /**
     * Mete una playlist en una carpeta. Sus lugares propios se borran: desde
     * ahora se ve donde se ve la carpeta. Los álbumes de la playlist se
     * habilitan en los lugares de la carpeta que administra quien la mueve (es
     * algo que se acaba de sumar); en los demás quedan como faltantes.
     *
     * @param  list<int>|null  $soloEn
     */
    public function ponerEnCarpeta(Playlist $playlist, Carpeta $carpeta, ?array $soloEn): int
    {
        return DB::transaction(function () use ($playlist, $carpeta, $soloEn) {
            $playlist->lugares()->detach();
            $playlist->carpeta()->associate($carpeta)->save();

            return $this->sumarAlbumes($this->albumesDePlaylist($playlist), $this->soloEn($this->lugaresDe($carpeta), $soloEn));
        });
    }

    /** La saca de su carpeta: queda suelta y privada, hasta que un admin la habilite. */
    public function sacarDeCarpeta(Playlist $playlist): void
    {
        $playlist->carpeta()->dissociate()->save();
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
            // Las que están en una carpeta se ven por la carpeta, no por sí mismas.
            $sueltas = array_values(array_map(intval(...), Playlist::query()
                ->whereKey($playlists)->whereNull('carpeta_id')->pluck('id')->all()));
            $nuevas = $this->agregados($lugar->playlists()->sync($sueltas));

            $albumes = [];
            foreach (Playlist::query()->whereIn('id', $nuevas)->get() as $playlist) {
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
            $nuevos = $this->agregados($lugar->scripts()->sync($scripts));

            $albumes = [];
            foreach (Script::query()->whereIn('id', $nuevos)->get() as $script) {
                $albumes = [...$albumes, ...$this->albumesDeScript($script)];
            }

            return $this->sumarAlbumes(array_values(array_unique($albumes)), [$lugar->id]);
        });
    }

    /**
     * Los temas que se sumaron después de habilitarla: sus álbumes, a los
     * lugares donde ya está (los que administra quien lo pide).
     *
     * @param  list<int>|null  $soloEn
     */
    public function completar(Playlist|Script|Carpeta $item, ?array $soloEn = null): int
    {
        return $this->sumarAlbumes($this->albumesDe($item), $this->soloEn($this->lugaresDe($item), $soloEn));
    }

    /**
     * Temas recién agregados a una playlist que ya está en lugares: sólo sus
     * álbumes, no los de toda la playlist.
     *
     * @param  list<int>  $pistas
     * @param  list<int>|null  $soloEn
     */
    public function pistasNuevas(Playlist $playlist, array $pistas, ?array $soloEn = null): int
    {
        $albumes = array_values(array_map(intval(...), Pista::query()
            ->whereKey(array_unique($pistas))
            ->distinct()
            ->pluck('album_id')
            ->all()));

        return $this->sumarAlbumes($albumes, $this->soloEn($this->lugaresDe($playlist), $soloEn));
    }

    /**
     * @param  list<int>  $lugares
     * @param  list<int>|null  $soloEn
     * @return list<int>
     */
    private function soloEn(array $lugares, ?array $soloEn): array
    {
        return $soloEn === null ? $lugares : array_values(array_intersect($lugares, $soloEn));
    }

    /**
     * Lo que sumó un sync().
     *
     * @param  array{attached: array<int|string>, detached: array<int|string>, updated: array<int|string>}  $cambios
     * @return list<int>
     */
    private function agregados(array $cambios): array
    {
        return array_values(array_map(intval(...), $cambios['attached']));
    }

    /**
     * Cuántos de sus álbumes faltan en alguno de sus lugares: temas que alguien
     * de ahí no puede escuchar. Con $soloEn, sólo en esos lugares.
     *
     * @param  list<int>|null  $soloEn
     */
    public function faltantes(Playlist|Script|Carpeta $item, ?array $soloEn = null): int
    {
        return count($this->paresQueFaltan($this->albumesDe($item), $this->soloEn($this->lugaresDe($item), $soloEn)));
    }

    /** @return list<int> */
    private function albumesDe(Playlist|Script|Carpeta $item): array
    {
        return match (true) {
            $item instanceof Playlist => $this->albumesDePlaylist($item),
            $item instanceof Script => $this->albumesDeScript($item),
            default => $this->albumesDeCarpeta($item),
        };
    }

    /**
     * Dónde se ve. Una playlist que está en una carpeta, donde se ve la carpeta.
     *
     * @return list<int>
     */
    private function lugaresDe(Playlist|Script|Carpeta $item): array
    {
        if ($item instanceof Playlist && $item->carpeta_id !== null && $item->carpeta !== null) {
            $item = $item->carpeta;
        }

        return array_values(array_map(intval(...), $item->lugares()->pluck('lugares.id')->all()));
    }

    /** @return list<int> */
    public function albumesDeCarpeta(Carpeta $carpeta): array
    {
        return $this->albumesDePistas(
            PlaylistItem::query()
                ->whereIn('playlist_id', $carpeta->playlists()->select('id'))
                ->whereNotNull('pista_id')
                ->select('pista_id'),
        );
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
