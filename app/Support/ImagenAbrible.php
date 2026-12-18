<?php

namespace App\Support;

/**
 * Si una imagen se puede abrir con GD sin tirar la página.
 *
 * GD descomprime la imagen entera en memoria (unos 4 bytes por píxel): un PNG
 * de pocos KB que dice medir 20 000 × 20 000 pediría 1,6 GB. Las medidas se
 * leen del encabezado, sin descomprimir nada.
 */
final class ImagenAbrible
{
    /** 40 megapíxeles: unos 160 MB en GD. Una carátula o un logo real no se acerca. */
    public const PIXELES_MAXIMOS = 40_000_000;

    public static function es(string $bytes): bool
    {
        $medidas = @getimagesizefromstring($bytes);

        if ($medidas === false) {
            return false;
        }

        [$ancho, $alto] = $medidas;

        return $ancho > 0 && $alto > 0 && $ancho * $alto <= self::PIXELES_MAXIMOS;
    }
}
