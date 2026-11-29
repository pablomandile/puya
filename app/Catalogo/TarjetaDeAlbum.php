<?php

namespace App\Catalogo;

use App\Models\Album;

/**
 * Un álbum en una grilla de carátulas (Álbumes, Intérpretes, el buscador).
 */
class TarjetaDeAlbum
{
    /**
     * @return array<string, mixed>
     */
    public static function de(Album $album): array
    {
        return [
            'id' => $album->id,
            'titulo' => $album->titulo,
            'interprete' => $album->interprete,
            'anio' => $album->anio,
            'portada' => $album->urlPortada(),
            'revisar' => $album->revisar,
        ];
    }
}
