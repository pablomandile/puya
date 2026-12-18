<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * El manual de uso: una página HTML sola (sin Inertia), pública, que explica
 * Puya con capturas, y el mismo manual en PDF.
 *
 * Las capturas y el PDF los genera Playwright en local con datos inventados
 * (npm run manual) y quedan en public/manual-de-uso como archivos estáticos. No se
 * indexa en buscadores.
 */
class ManualController extends Controller
{
    public const PDF = 'manual-de-uso/manual-de-uso.pdf';

    public const NOMBRE_PDF = 'Manual de uso - Puya.pdf';

    public function __invoke(): Response
    {
        return response()
            ->view('manual', ['pdf' => self::urlVersionada(self::PDF)])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * La URL de un archivo de public/ con su fecha de modificación: el CDN del
     * hosting cachea una semana, y así una captura nueva se ve enseguida. Null
     * si el archivo todavía no se generó.
     */
    public static function urlVersionada(string $ruta): ?string
    {
        $archivo = public_path($ruta);

        return is_file($archivo) ? asset($ruta).'?v='.filemtime($archivo) : null;
    }
}
