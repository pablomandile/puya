<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Album;
use App\Models\Carpeta;
use App\Models\Lugar;
use App\Models\Playlist;
use App\Models\Script;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * El registro de cambios: quién cambió qué y cuándo. Sólo el superadmin.
 * Se filtra por persona y por tipo de cosa; lo más nuevo, arriba.
 */
class ActividadController extends Controller
{
    private const POR_PAGINA = 50;

    public function index(Request $request): Response
    {
        $usuario = $request->integer('usuario') ?: null;
        $tipo = $request->string('tipo')->toString();
        $tipo = isset(Actividad::TIPOS[$tipo]) ? $tipo : null;

        $pagina = Actividad::query()
            ->with('user:id,name')
            ->when($usuario, fn (Builder $q) => $q->where('user_id', $usuario))
            ->when($tipo, fn (Builder $q) => $q->where('sujeto_tipo', $tipo))
            ->orderByDesc('id')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        /** @var list<Actividad> $lineas */
        $lineas = $pagina->items();
        $siguen = $this->losQueSiguen($lineas);

        return Inertia::render('admin/Actividad', [
            'lineas' => array_map(fn (Actividad $a) => [
                'id' => $a->id,
                'cuando' => $a->created_at?->toIso8601String(),
                'usuario' => $a->user ? ['id' => $a->user->id, 'name' => $a->user->name] : null,
                'tipo' => $a->sujeto_tipo,
                'nombre' => $a->sujeto_nombre,
                'url' => isset($siguen[$a->sujeto_tipo][$a->sujeto_id]) ? $this->urlDe($a) : null,
                'descripcion' => $a->descripcion,
            ], $lineas),
            'pagina' => [
                'actual' => $pagina->currentPage(),
                'ultima' => $pagina->lastPage(),
                'total' => $pagina->total(),
                'anterior' => $pagina->previousPageUrl(),
                'siguiente' => $pagina->nextPageUrl(),
            ],
            'filtro' => ['usuario' => $usuario, 'tipo' => $tipo],
            'tipos' => collect(Actividad::TIPOS)->map(fn (string $nombre, string $clave) => ['valor' => $clave, 'nombre' => $nombre])->values(),
            // Para elegir a quién mirar: quienes tienen algo en el registro.
            'usuarios' => User::query()
                ->whereIn('id', Actividad::query()->select('user_id')->whereNotNull('user_id')->distinct())
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]),
        ]);
    }

    /**
     * De lo que se nombra en esta página, lo que todavía existe (para
     * enlazarlo): [tipo => [id => true]].
     *
     * @param  list<Actividad>  $lineas
     * @return array<string, array<int, bool>>
     */
    private function losQueSiguen(array $lineas): array
    {
        $modelos = [
            'playlist' => Playlist::class,
            'carpeta' => Carpeta::class,
            'script' => Script::class,
            'album' => Album::class,
            'lugar' => Lugar::class,
        ];
        $siguen = [];

        foreach (collect($lineas)->groupBy('sujeto_tipo') as $tipo => $grupo) {
            if (! isset($modelos[$tipo])) {
                continue;
            }

            $ids = $grupo->pluck('sujeto_id')->filter()->unique()->values()->all();
            $siguen[$tipo] = $modelos[$tipo]::query()->whereKey($ids)->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => true])->all();
        }

        return $siguen;
    }

    private function urlDe(Actividad $a): ?string
    {
        return match ($a->sujeto_tipo) {
            'playlist' => route('playlists.show', $a->sujeto_id),
            'carpeta' => route('carpetas.show', $a->sujeto_id),
            'script' => route('scripts.show', $a->sujeto_id),
            'album' => route('albums.show', $a->sujeto_id),
            'lugar' => route('admin.lugares.show', $a->sujeto_id),
            default => null,
        };
    }
}
