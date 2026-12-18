<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las cabeceras de seguridad de todo lo que contesta Laravel, incluidos los
 * archivos (carátulas, logos, audio, PDF). Lo estático que no pasa por PHP
 * (/build, capturas, íconos) las recibe del .htaccess.
 */
class CabecerasDeSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        // Que el navegador no adivine el tipo: una «imagen» nunca corre como HTML.
        $respuesta->headers->set('X-Content-Type-Options', 'nosniff');
        // Nadie puede meter Puya en un iframe de otro sitio (clickjacking).
        $respuesta->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $respuesta->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        /*
         * Sólo HTTPS durante un año. Sin includeSubDomains: bambudev.com.ar
         * tiene otros subdominios que no son de esta app.
         */
        if (app()->isProduction()) {
            $respuesta->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // La versión de PHP no le sirve a nadie más que a quien busca agujeros.
        $respuesta->headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $respuesta;
    }
}
