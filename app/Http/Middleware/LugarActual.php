<?php

namespace App\Http\Middleware;

use App\Models\Lugar;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * El lugar donde la persona dice que está, y con él su rol. Se elige al
 * entrar y queda en la sesión; acá se vuelve a mirar en cada pedido contra
 * sus lugares de ahora (un admin puede habérselo sacado en el medio).
 *
 * Si pertenece a un solo lugar, es ese. Si pertenece a varios y no eligió,
 * una página la manda a elegir; los demás pedidos (el audio, los fetch)
 * siguen sin lugar, y sin lugar sólo se ve lo propio. El superadmin ve todo:
 * no necesita elegir.
 *
 * Va antes de HandleInertiaRequests, que comparte el rol con la interfaz.
 */
class LugarActual
{
    public const SESION = 'lugar_actual';

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof User || ! $usuario->estaAprobado() || $usuario->esSuperadmin()) {
            return $next($request);
        }

        /** @var Collection<int, Lugar> $suyos */
        $suyos = $usuario->lugares()->get();
        $elegido = $suyos->firstWhere('id', (int) $request->session()->get(self::SESION));

        if ($elegido === null && $suyos->count() === 1) {
            $elegido = $suyos->first();
            $request->session()->put(self::SESION, $elegido->id);
        }

        if ($elegido === null) {
            $request->session()->forget(self::SESION);

            if ($suyos->count() > 1 && $this->esUnaPagina($request) && $this->pideLugar($request)) {
                return redirect()->route('lugar.elegir');
            }
        }

        /** @var object{rol: string}|null $pivot */
        $pivot = $elegido?->getRelation('pivot');
        $usuario->establecerLugar($elegido, $pivot?->rol);

        return $next($request);
    }

    /** Las pantallas de escuchar y administrar; no el manual, los ajustes ni la elección misma. */
    private function pideLugar(Request $request): bool
    {
        $ruta = $request->route();

        return $ruta instanceof Route
            && in_array('aprobado', $ruta->gatherMiddleware(), true)
            && ! $request->routeIs('lugar.*');
    }

    /** Una navegación (del navegador o de Inertia), no el audio ni un fetch. */
    private function esUnaPagina(Request $request): bool
    {
        return $request->isMethod('GET')
            && ($request->header('X-Inertia') !== null || str_contains((string) $request->header('Accept'), 'text/html'));
    }
}
