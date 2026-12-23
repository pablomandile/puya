<?php

namespace App\Http\Middleware;

use App\Models\Carpeta;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Inertia\Support\Header;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Una URL de Inertia devuelve dos cuerpos distintos según el header
     * `X-Inertia`: el HTML de arranque para una navegación, el JSON de la página
     * para un XHR. Lo único que se lo dice a una caché es el `Vary`, y el CDN de
     * Hostinger lo **borra** cuando comprime con brotli — que es lo que pide
     * cualquier navegador real. Sin esto, el navegador guarda el JSON bajo la URL
     * pelada y, al restaurar una pestaña descartada, muestra el JSON crudo en
     * pantalla en vez de la app.
     *
     * Va acá y no en un middleware aparte: el de Inertia setea el `Vary` y puede
     * reemplazar la respuesta entera en `onVersionChange()`. Cualquier middleware
     * agregado después del suyo corre su parte de salida antes, y quedaría pisado.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        // El CDN lo borra igual, pero se declara: es lo correcto y sirve en
        // cualquier intermediario que sí lo respete.
        $response->headers->set('Vary', Header::INERTIA.', Accept-Encoding');

        /*
         * `no-store` y no `no-cache`: `no-cache` permite guardar y sólo obliga a
         * revalidar, y una navegación de historial —que es exactamente este bug—
         * saltea la revalidación.
         *
         * Y sólo sobre la respuesta XHR, **nunca** sobre el HTML: `no-store` en el
         * documento principal desactiva el back/forward cache de Chrome y convierte
         * cada "atrás" en una ida completa a la red, sin ningún síntoma que lo
         * delate. Por eso hay un test que lo fija.
         */
        if ($request->header(Header::INERTIA)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                // Sólo lo que la interfaz usa: el modelo entero viajaría en cada
                // respuesta, incluidos campos que no le importan a nadie.
                'user' => $request->user() ? [
                    'id' => $request->user()->id,
                    'name' => $request->user()->name,
                    'email' => $request->user()->email,
                    'avatar' => $request->user()->avatar_url,
                    // El rol y los permisos son los del lugar donde está (ver LugarActual).
                    'rol' => $request->user()->rolActual,
                    'esSuperadmin' => $request->user()->esSuperadmin(),
                    'esAdmin' => $request->user()->esAdmin(),
                    'esEditor' => $request->user()->esEditor(),
                    'puedeGuardarSinConexion' => $request->user()->puedeGuardarSinConexion(),
                    'lugarActual' => $request->user()->lugarActual?->paraLaVista(),
                    'variosLugares' => $request->user()->estaAprobado() && ! $request->user()->esSuperadmin()
                        && $request->user()->lugares()->count() > 1,
                ] : null,
            ],
            /*
             * Las playlists de la barra lateral: las mías primero y después
             * las de los demás que veo (las de mis lugares). Sólo para quien ya
             * puede escuchar; una closure, así una recarga parcial que no la
             * pide no la calcula.
             */
            'playlists' => fn () => $this->playlists($request->user()),
            'carpetas' => fn () => $this->carpetas($request->user()),
            'scripts' => fn () => $this->scripts($request->user()),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * `privada`: no está en ningún lugar; sólo la ven su dueño y los admins.
     * `carpeta`: la carpeta donde va en la barra. Si quien mira no ve esa
     * carpeta (la playlist es suya pero la carpeta no), va suelta.
     *
     * `grupo`: es un grupo (se inserta en otras; va aparte en la barra).
     *
     * @return list<array{id: int, nombre: string, mia: bool, editable: bool, autor: string, privada: bool, carpeta: int|null, grupo: bool}>
     */
    private function playlists(?User $usuario): array
    {
        if ($usuario === null || ! $usuario->estaAprobado()) {
            return [];
        }

        $carpetas = array_flip(array_column($this->carpetas($usuario), 'id'));

        return array_values(Playlist::query()
            ->visiblesPara($usuario)
            ->withCount('lugares')
            ->with('user:id,name')
            ->orderByRaw('user_id = ? desc', [$usuario->id])
            ->orderBy('nombre')
            ->get()
            ->sortBy([
                fn (Playlist $a, Playlist $b) => ($b->user_id === $usuario->id) <=> ($a->user_id === $usuario->id),
                fn (Playlist $a, Playlist $b) => strnatcasecmp($a->nombre, $b->nombre),
            ])
            ->map(fn (Playlist $p) => [
                'id' => $p->id,
                'nombre' => $p->nombre,
                'mia' => $p->user_id === $usuario->id,
                // Ya se sabe que la ve: no hace falta preguntarle a la base otra vez.
                'editable' => $p->user_id === $usuario->id || $usuario->esEditor(),
                'autor' => $p->user->name,
                // Adentro de una carpeta, lo privado lo dice la carpeta.
                'privada' => $p->carpeta_id === null && $p->lugares_count === 0,
                'carpeta' => $p->carpeta_id !== null && isset($carpetas[$p->carpeta_id]) ? $p->carpeta_id : null,
                'grupo' => $p->es_grupo,
            ])
            ->all());
    }

    /**
     * Las carpetas de la barra, como las playlists: las mías primero.
     *
     * @return list<array{id: int, nombre: string, mia: bool, editable: bool, autor: string, privada: bool}>
     */
    private function carpetas(?User $usuario): array
    {
        if ($usuario === null || ! $usuario->estaAprobado()) {
            return [];
        }

        return $this->carpetasCalculadas ??= array_values(Carpeta::query()
            ->visiblesPara($usuario)
            ->withCount('lugares')
            ->with('user:id,name')
            ->get()
            ->sortBy([
                fn (Carpeta $a, Carpeta $b) => ($b->user_id === $usuario->id) <=> ($a->user_id === $usuario->id),
                fn (Carpeta $a, Carpeta $b) => strnatcasecmp($a->nombre, $b->nombre),
            ])
            ->map(fn (Carpeta $c) => [
                'id' => $c->id,
                'nombre' => $c->nombre,
                'mia' => $c->user_id === $usuario->id,
                'editable' => $c->user_id === $usuario->id || $usuario->esEditor(),
                'autor' => $c->user->name,
                'privada' => $c->lugares_count === 0,
            ])
            ->all());
    }

    /** @var list<array{id: int, nombre: string, mia: bool, editable: bool, autor: string, privada: bool}>|null */
    private ?array $carpetasCalculadas = null;

    /**
     * @return list<array{id: int, nombre: string, privado: bool, editable: bool}>
     */
    private function scripts(?User $usuario): array
    {
        if ($usuario === null || ! $usuario->estaAprobado()) {
            return [];
        }

        return array_values(Script::query()
            ->visiblesPara($usuario)
            ->withCount('lugares')
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'user_id'])
            ->map(fn (Script $s) => [
                'id' => $s->id,
                'nombre' => $s->nombre,
                'privado' => $s->lugares_count === 0,
                'editable' => $s->user_id === $usuario->id || $usuario->esEditor(),
            ])
            ->all());
    }
}
