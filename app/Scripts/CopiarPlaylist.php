<?php

namespace App\Scripts;

use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\Script;
use App\Models\ScriptBloque;
use Illuminate\Support\Facades\DB;

/**
 * Copia una playlist al final de un script, como un bloque con su título.
 *
 * Es una copia fija: se guarda el texto de cada tema tal como está ahora. Si
 * después la playlist cambia o se borra, o se borra un tema del catálogo, el
 * script queda como estaba. Entran todos los temas y las pausas (la nota de
 * una pausa queda como su comentario): los checkboxes son de cada oyente y el
 * script es de todos.
 */
class CopiarPlaylist
{
    public function __invoke(Script $script, Playlist $playlist): ScriptBloque
    {
        $playlist->load('items.pista.album');

        return DB::transaction(function () use ($script, $playlist) {
            $bloque = $script->bloques()->create([
                'playlist_id' => $playlist->id,
                'titulo' => $playlist->nombre,
                'posicion' => (int) $script->bloques()->max('posicion') + 1,
            ]);

            $ahora = now();

            $bloque->lineas()->insert($playlist->items->values()->map(fn (PlaylistItem $item, int $i) => [
                'bloque_id' => $bloque->id,
                'posicion' => $i + 1,
                'created_at' => $ahora,
                'updated_at' => $ahora,
                ...($item->pista === null ? [
                    // Una pausa: un silencio, sin tema.
                    'pista_id' => null,
                    'desde_seg' => null,
                    'hasta_seg' => null,
                    'es_pausa' => true,
                    'titulo' => 'Pausa',
                    'interprete' => null,
                    'album' => null,
                    'duracion_seg' => (int) $item->pausa_seg,
                    // La nota de la pausa es su comentario en el script.
                    'comentario' => $item->pausa_nota,
                ] : [
                    'pista_id' => $item->pista->id,
                    // Si es una parte de un tema dividido, el mismo tramo.
                    'desde_seg' => $item->desde_seg,
                    'hasta_seg' => $item->hasta_seg,
                    'es_pausa' => false,
                    'titulo' => $item->pista->titulo,
                    // Si el tema no tiene intérprete propio, el del álbum (como en las listas).
                    'interprete' => $item->pista->interprete ?? $item->pista->album->interprete,
                    'album' => $item->pista->album->titulo,
                    'duracion_seg' => $item->esParte() ? $item->duracion() : $item->pista->duracion_seg,
                    'comentario' => null,
                ]),
            ])->all());

            $script->touch();

            return $bloque;
        });
    }
}
