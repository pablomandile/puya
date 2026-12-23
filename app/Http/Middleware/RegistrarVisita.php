<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\Visita;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Anota el día en que alguien entra (para las estadísticas): un renglón por
 * persona, lugar y día. Mientras sigue navegando, mueve la hora de la última
 * vez, pero como mucho cada MINUTOS minutos: la sesión recuerda la visita y
 * la mayoría de las páginas no tocan la base.
 *
 * Sólo las páginas (no el audio ni los fetch) y sólo cuentas aprobadas. Va
 * después de LugarActual, que dice desde dónde.
 */
class RegistrarVisita
{
    private const SESION = 'visita';

    private const MINUTOS = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof User && $usuario->estaAprobado() && $this->esUnaPagina($request) && $request->hasSession()) {
            $this->anotar($request, $usuario);
        }

        return $next($request);
    }

    private function anotar(Request $request, User $usuario): void
    {
        $ahora = now();
        $fecha = now(Visita::ZONA)->toDateString();
        $lugar = $usuario->lugarActual?->id;
        $clave = $fecha.'|'.($lugar ?? '-');

        /** @var array{clave: string, id: int, marcada: int}|null $sesion */
        $sesion = $request->session()->get(self::SESION);

        if ($sesion !== null && $sesion['clave'] === $clave) {
            if ($ahora->getTimestamp() - $sesion['marcada'] >= self::MINUTOS * 60) {
                Visita::query()->whereKey($sesion['id'])->update(['ultima' => $ahora]);
                $request->session()->put(self::SESION, [...$sesion, 'marcada' => $ahora->getTimestamp()]);
            }

            return;
        }

        $visita = Visita::query()->firstOrCreate(
            ['user_id' => $usuario->id, 'lugar_id' => $lugar, 'fecha' => $fecha],
            ['primera' => $ahora, 'ultima' => $ahora],
        );

        if (! $visita->wasRecentlyCreated) {
            $visita->update(['ultima' => $ahora]);
        }

        $request->session()->put(self::SESION, ['clave' => $clave, 'id' => $visita->id, 'marcada' => $ahora->getTimestamp()]);
    }

    /** Una navegación (del navegador o de Inertia), no el audio ni un fetch. */
    private function esUnaPagina(Request $request): bool
    {
        return $request->isMethod('GET')
            && ($request->header('X-Inertia') !== null || str_contains((string) $request->header('Accept'), 'text/html'));
    }
}
