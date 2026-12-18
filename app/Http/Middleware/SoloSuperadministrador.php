<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lo global (el catálogo, la nube, los lugares, las descargas): sólo el
 * superadmin. 404 y no 403, como SoloAdministrador.
 */
class SoloSuperadministrador
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->esSuperadmin(), 404);

        return $next($request);
    }
}
