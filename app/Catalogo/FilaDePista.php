<?php

namespace App\Catalogo;

use App\Models\Pista;

/**
 * Una canción tal como la muestran las listas (Canciones, el buscador y, más
 * adelante, las playlists) y como la va a recibir la cola del reproductor.
 * Necesita el álbum cargado.
 */
class FilaDePista
{
    /**
     * @return array<string, mixed>
     */
    public static function de(Pista $pista): array
    {
        $album = $pista->album;

        return [
            'id' => $pista->id,
            'titulo' => $pista->titulo,
            // Si la pista no tiene intérprete propio, el del álbum.
            'interprete' => $pista->interprete ?? $album->interprete,
            'numero' => $pista->numero,
            'disco' => $pista->disco,
            'anio' => $pista->anio ?? $album->anio,
            'genero' => $pista->genero ?? $album->genero,
            'duracion' => $pista->duracion_seg,
            // Está sólo en la nube: al darle play hay que traerla primero.
            'enLaNube' => ! $pista->estaEnElServer() && $pista->en_nube,
            'album' => [
                'id' => $album->id,
                'titulo' => $album->titulo,
                'interprete' => $album->interprete,
                'portada' => $album->urlPortada(),
            ],
        ];
    }
}
