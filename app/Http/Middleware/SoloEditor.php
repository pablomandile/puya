<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guardar sin conexión: el editor o el admin del lugar donde está (o el
 * superadmin). 404 y no 403, como SoloAdministrador.
 */
class SoloEditor
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->puedeGuardarSinConexion(), 404);

        return $next($request);
    }
}
