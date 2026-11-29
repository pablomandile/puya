<?php

namespace App\Catalogo;

/**
 * Lo que comparten las búsquedas con LIKE.
 *
 * Alcanza para el volumen de la biblioteca (miles de canciones, no millones) y,
 * con utf8mb4_unicode_ci, no distingue mayúsculas ni acentos: «cancion»
 * encuentra «Canción».
 */
class Buscar
{
    public const MINIMO = 2;

    /**
     * Que un «%» o un «_» que alguien escribe se busquen tal cual y no como
     * comodines. Se escapa con «!» (y no con la barra) para no pelear con el
     * escapado de MySQL.
     */
    public static function escapar(string $texto): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $texto);
    }

    public static function patron(string $texto): string
    {
        return '%'.self::escapar($texto).'%';
    }
}
