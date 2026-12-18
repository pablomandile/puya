<?php

namespace App\Lugares;

use App\Support\ImagenAbrible;
use GdImage;
use Throwable;

/**
 * Deja el logo de un lugar como un PNG chico, con su transparencia.
 *
 * No usa NormalizarImagen (la de las carátulas): esa pasa todo a JPG, y un logo
 * con fondo transparente quedaría con un cuadrado negro. Y a diferencia de las
 * carátulas, si GD no puede leerla no se guarda tal cual: la ruta del logo es
 * pública y siempre responde image/png, así que sólo se guarda lo que GD rehízo.
 */
class NormalizarLogo
{
    /**
     * El lado más largo. En la página del lugar se muestra hasta 448 px de
     * ancho: con 1024 se ve nítido también en pantallas con mucha densidad.
     */
    private const LADO_MAXIMO = 1024;

    public function __invoke(string $bytes): ?string
    {
        if (! ImagenAbrible::es($bytes)) {
            return null;
        }

        try {
            $original = @imagecreatefromstring($bytes);

            if ($original === false) {
                return null;
            }

            $ancho = imagesx($original);
            $alto = imagesy($original);
            $escala = min(1, self::LADO_MAXIMO / max($ancho, $alto));
            $nuevoAncho = max(1, (int) round($ancho * $escala));
            $nuevoAlto = max(1, (int) round($alto * $escala));

            $logo = imagecreatetruecolor($nuevoAncho, $nuevoAlto);

            // Lienzo transparente, para que un png o un webp con alfa lo conserve.
            imagealphablending($logo, false);
            imagesavealpha($logo, true);
            imagefill($logo, 0, 0, (int) imagecolorallocatealpha($logo, 0, 0, 0, 127));

            imagecopyresampled($logo, $original, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);
            imagedestroy($original);

            return $this->png($logo);
        } catch (Throwable) {
            return null;
        }
    }

    private function png(GdImage $imagen): ?string
    {
        ob_start();
        imagepng($imagen, null, 9);
        $png = (string) ob_get_clean();
        imagedestroy($imagen);

        return $png !== '' ? $png : null;
    }
}
