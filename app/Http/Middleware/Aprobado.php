<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deja pasar sólo a quien un admin ya habilitó.
 *
 * El pendiente y el bloqueado tienen sesión —así aparecen en la lista del
 * admin y saben en qué estado están—, pero no ven ni escuchan nada.
 */
class Aprobado
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->estaAprobado()) {
            return $next($request);
        }

        // El audio y los pedidos de datos no tienen a dónde redirigir.
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403);
        }

        return redirect()->route('espera');
    }
}
