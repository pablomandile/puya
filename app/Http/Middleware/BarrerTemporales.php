<?php

namespace App\Http\Middleware;

use App\Nube\TraerPista;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Barre las copias temporales abandonadas (de lo que se trajo de la nube sólo
 * para descargarlo) sin depender de que alguien pida otra.
 *
 * Una copia queda abandonada si se cortó la descarga, se cerró la pestaña o la
 * nube terminó de mandarla después de que el navegador dejó de esperar. Antes
 * se barrían sólo al preparar otra copia, y si eso no volvía a pasar quedaban
 * ocupando lugar para siempre. No hay cron en el hosting: lo hace cualquier
 * request, después de mandar la respuesta y a lo sumo cada diez minutos.
 */
class BarrerTemporales
{
    private const CADA_MINUTOS = 10;

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        // add() sólo escribe si no existe: el primero en llegar barre, el resto sigue de largo.
        if (Cache::add('puya:barrido-de-temporales', true, now()->addMinutes(self::CADA_MINUTOS))) {
            app(TraerPista::class)->barrerTemporalesViejos();
        }
    }
}
