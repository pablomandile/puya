<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sólo editores y admins: armar y cambiar scripts.
 *
 * 403 y no 404 (a diferencia de SoloAdministrador): los scripts los ve todo el
 * mundo, así que no hay nada que esconder; sólo no se pueden cambiar.
 */
class SoloEditor
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->esEditor(), 403, 'Los scripts los arman los editores y los admins.');

        return $next($request);
    }
}
