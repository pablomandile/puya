<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Actividad;
use App\Models\Album;
use App\Models\Escucha;
use App\Models\Lugar;
use App\Models\Pista;
use App\Models\Playlist;
use App\Models\User;
use App\Models\Visita;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Estadísticas de uso, por persona y por lugar. Sólo el superadmin.
 *
 * Salen de tres registros: las visitas (qué días entra cada uno y desde dónde),
 * las escuchas (qué suena y cuánto) y la actividad (los cambios). Se filtran
 * por período, por lugar y por persona. El lugar es desde dónde estaba la
 * persona en ese momento; el superadmin no está en ninguno («Sin lugar»).
 */
class EstadisticasController extends Controller
{
    /** Los períodos que se pueden elegir, en días (0: todo). */
    private const PERIODOS = [7, 30, 90, 365, 0];

    private const EN_EL_TOP = 10;

    /** El filtro de lugar para «sin lugar» (el superadmin). */
    private const SIN_LUGAR = 'ninguno';

    public function index(Request $request): Response
    {
        $dias = in_array($request->integer('dias', 30), self::PERIODOS, true) ? $request->integer('dias', 30) : 30;
        $desde = $dias > 0 ? CarbonImmutable::now()->subDays($dias) : null;
        $desdeFecha = $dias > 0 ? CarbonImmutable::now(Visita::ZONA)->subDays($dias - 1)->toDateString() : null;

        $lugar = $request->query('lugar');
        $lugar = $lugar === self::SIN_LUGAR ? self::SIN_LUGAR : (Lugar::query()->whereKey((int) $lugar)->value('id'));
        $usuario = $request->integer('usuario') ?: null;

        /*
         * Cada consulta, con los filtros. `$porLugar`: false para la tabla por
         * lugar, que muestra todos los lugares (con el resto de los filtros).
         */
        $filtrar = function (Builder $q, string $fecha, bool $porLugar = true) use ($desde, $desdeFecha, $lugar, $usuario): Builder {
            return $q
                ->when($fecha === 'fecha' ? $desdeFecha : $desde, fn (Builder $q, $d) => $q->where($fecha, '>=', $d))
                ->when($porLugar && $lugar === self::SIN_LUGAR, fn (Builder $q) => $q->whereNull('lugar_id'))
                ->when($porLugar && is_int($lugar), fn (Builder $q) => $q->where('lugar_id', $lugar))
                ->when($usuario, fn (Builder $q) => $q->where('user_id', $usuario));
        };

        $escuchas = fn (bool $porLugar = true) => $filtrar(Escucha::query(), 'created_at', $porLugar);
        $visitas = fn (bool $porLugar = true) => $filtrar(Visita::query(), 'fecha', $porLugar);
        $cambios = fn (bool $porLugar = true) => $filtrar(Actividad::query(), 'created_at', $porLugar);
        $totales = $escuchas()
            ->selectRaw('coalesce(sum(segundos), 0) as segundos, coalesce(sum(case when segundos >= ? then 1 else 0 end), 0) as reproducciones', [Escucha::REPRODUCCION])
            ->first();

        return Inertia::render('admin/Estadisticas', [
            'filtro' => ['dias' => $dias, 'lugar' => $lugar, 'usuario' => $usuario],
            'periodos' => self::PERIODOS,
            // Desde cuándo hay datos: lo de antes no se registraba.
            'desde' => Visita::query()->min('primera'),
            'totales' => [
                'personas' => (int) $visitas()->distinct()->count('user_id'),
                'segundos' => (int) $totales?->getAttribute('segundos'),
                'reproducciones' => (int) $totales?->getAttribute('reproducciones'),
                'cambios' => $cambios()->count(),
            ],
            'porLugar' => $this->porLugar($escuchas(false), $visitas(false), $cambios(false)),
            'porPersona' => $this->porPersona($escuchas(), $visitas(), $cambios(), $lugar, $usuario),
            'temas' => $this->top($escuchas(), 'pista_id', fn (array $ids) => Pista::query()->with('album:id,titulo')->whereKey($ids)->get()
                ->mapWithKeys(fn (Pista $p) => [$p->id => ['nombre' => $p->titulo, 'detalle' => $p->album?->titulo, 'url' => route('albums.show', $p->album_id)]])->all()),
            'albums' => $this->top($escuchas(), 'album_id', fn (array $ids) => Album::query()->whereKey($ids)->get()
                ->mapWithKeys(fn (Album $a) => [$a->id => ['nombre' => $a->titulo, 'detalle' => $a->interprete, 'url' => route('albums.show', $a->id)]])->all()),
            'playlists' => $this->top($escuchas(), 'playlist_id', fn (array $ids) => Playlist::query()->with('user:id,name')->whereKey($ids)->get()
                ->mapWithKeys(fn (Playlist $p) => [$p->id => ['nombre' => $p->nombre, 'detalle' => $p->user->name, 'url' => route('playlists.show', $p->id)]])->all()),
            'lugares' => Lugar::query()->orderByRaw('tipo = ? desc', [Lugar::TIPO_CENTRO])->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Lugar $l) => ['id' => $l->id, 'nombre' => $l->nombre]),
            'usuarios' => User::query()->where('estado', User::ESTADO_APROBADO)->orderBy('name')->get(['id', 'name'])
                ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name]),
        ]);
    }

    /**
     * Una fila por lugar (y «Sin lugar», si hubo algo): cuántas personas
     * tiene, cuántas entraron, cuánto se escuchó y cuántos cambios hubo.
     *
     * @param  Builder<Escucha>  $escuchas
     * @param  Builder<Visita>  $visitas
     * @param  Builder<Actividad>  $cambios
     * @return list<array<string, mixed>>
     */
    private function porLugar(Builder $escuchas, Builder $visitas, Builder $cambios): array
    {
        $oido = $escuchas->groupBy('lugar_id')
            ->selectRaw('lugar_id, sum(segundos) as segundos, sum(case when segundos >= ? then 1 else 0 end) as reproducciones', [Escucha::REPRODUCCION])
            ->get()->keyBy(fn ($f) => (string) $f->getAttribute('lugar_id'));
        $activas = $visitas->groupBy('lugar_id')
            ->selectRaw('lugar_id, count(distinct user_id) as personas')
            ->pluck('personas', 'lugar_id');
        $hechos = $cambios->groupBy('lugar_id')
            ->selectRaw('lugar_id, count(*) as cambios')
            ->pluck('cambios', 'lugar_id');

        $fila = fn (?int $id, string $nombre, ?int $miembros) => [
            'id' => $id ?? self::SIN_LUGAR,
            'nombre' => $nombre,
            'miembros' => $miembros,
            'activas' => (int) ($activas[$id ?? ''] ?? 0),
            'segundos' => (int) (($oido[(string) $id] ?? null)?->getAttribute('segundos') ?? 0),
            'reproducciones' => (int) (($oido[(string) $id] ?? null)?->getAttribute('reproducciones') ?? 0),
            'cambios' => (int) ($hechos[$id ?? ''] ?? 0),
        ];

        $filas = Lugar::query()->withCount('users')->orderByRaw('tipo = ? desc', [Lugar::TIPO_CENTRO])->orderBy('nombre')->get()
            ->map(fn (Lugar $l) => $fila($l->id, $l->nombre, $l->users_count))
            ->all();

        $sinLugar = $fila(null, 'Sin lugar (superadmin)', null);
        if ($sinLugar['activas'] + $sinLugar['segundos'] + $sinLugar['cambios'] > 0) {
            $filas[] = $sinLugar;
        }

        return array_values($filas);
    }

    /**
     * Una fila por persona: las del lugar elegido (o todas las aprobadas) más
     * cualquiera que haya hecho algo en el período, aunque ahora esté en otro
     * lado. Primero las que más escucharon; al final, las que no entraron.
     *
     * @param  Builder<Escucha>  $escuchas
     * @param  Builder<Visita>  $visitas
     * @param  Builder<Actividad>  $cambios
     * @return list<array<string, mixed>>
     */
    private function porPersona(Builder $escuchas, Builder $visitas, Builder $cambios, int|string|null $lugar, ?int $usuario): array
    {
        $oido = $escuchas->groupBy('user_id')
            ->selectRaw('user_id, sum(segundos) as segundos, sum(case when segundos >= ? then 1 else 0 end) as reproducciones', [Escucha::REPRODUCCION])
            ->get()->keyBy('user_id');
        $dias = $visitas->groupBy('user_id')
            ->selectRaw('user_id, count(distinct fecha) as dias')
            ->pluck('dias', 'user_id');
        $hechos = $cambios->groupBy('user_id')
            ->selectRaw('user_id, count(*) as cambios')
            ->pluck('cambios', 'user_id');

        $ids = collect([...$oido->keys(), ...$dias->keys(), ...$hechos->keys()])->map(fn ($id) => (int) $id);

        $personas = User::query()
            ->with('lugares:id,nombre')
            ->where(fn (Builder $q) => $q
                ->whereKey($ids->all())
                ->orWhere(fn (Builder $q) => $q
                    ->where('estado', User::ESTADO_APROBADO)
                    ->when(is_int($lugar), fn (Builder $q) => $q->whereHas('lugares', fn (Builder $l) => $l->whereKey($lugar)))
                    ->when($lugar === self::SIN_LUGAR, fn (Builder $q) => $q->where('superadmin', true))))
            ->when($usuario, fn (Builder $q) => $q->whereKey($usuario))
            ->get();

        // El último acceso, sin importar el período: una página o un tema que sonó.
        $ultimaVisita = Visita::query()->whereIn('user_id', $personas->modelKeys())->groupBy('user_id')->selectRaw('user_id, max(ultima) as ultima')->pluck('ultima', 'user_id');
        $ultimaEscucha = Escucha::query()->whereIn('user_id', $personas->modelKeys())->groupBy('user_id')->selectRaw('user_id, max(updated_at) as ultima')->pluck('ultima', 'user_id');

        return array_values($personas
            ->map(function (User $u) use ($oido, $dias, $hechos, $ultimaVisita, $ultimaEscucha) {
                $ultima = collect([$ultimaVisita[$u->id] ?? null, $ultimaEscucha[$u->id] ?? null])
                    ->filter()->map(fn ($f) => CarbonImmutable::parse((string) $f, 'UTC'))->max();

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'lugares' => $u->superadmin ? 'Superadmin' : $u->lugares->map(fn (Lugar $l) => $l->nombre)->join(', '),
                    'ultimo' => $ultima?->toIso8601String(),
                    'dias' => (int) ($dias[$u->id] ?? 0),
                    'segundos' => (int) (($oido[$u->id] ?? null)?->getAttribute('segundos') ?? 0),
                    'reproducciones' => (int) (($oido[$u->id] ?? null)?->getAttribute('reproducciones') ?? 0),
                    'cambios' => (int) ($hechos[$u->id] ?? 0),
                ];
            })
            ->sortBy([
                ['segundos', 'desc'],
                ['dias', 'desc'],
                ['cambios', 'desc'],
                fn (array $a, array $b) => strnatcasecmp($a['name'], $b['name']),
            ])
            ->all());
    }

    /**
     * Lo más escuchado por `$columna` (tema, álbum o playlist): por
     * reproducciones y, a la par, por tiempo.
     *
     * @param  Builder<Escucha>  $escuchas
     * @param  callable(list<int>): array<int, array{nombre: string, detalle: string|null, url: string}>  $nombres
     * @return list<array<string, mixed>>
     */
    private function top(Builder $escuchas, string $columna, callable $nombres): array
    {
        $filas = $escuchas->whereNotNull($columna)
            ->groupBy($columna)
            ->select("{$columna} as id")
            ->selectRaw('sum(segundos) as segundos, sum(case when segundos >= ? then 1 else 0 end) as reproducciones, count(distinct user_id) as personas', [Escucha::REPRODUCCION])
            ->orderByDesc('reproducciones')
            ->orderByDesc('segundos')
            ->limit(self::EN_EL_TOP)
            ->get();

        $datos = $nombres(array_values($filas->map(fn ($f) => (int) $f->getAttribute('id'))->all()));

        return array_values($filas
            ->filter(fn ($f) => isset($datos[(int) $f->getAttribute('id')]))
            ->map(fn ($f) => [
                ...$datos[(int) $f->getAttribute('id')],
                'id' => (int) $f->getAttribute('id'),
                'segundos' => (int) $f->getAttribute('segundos'),
                'reproducciones' => (int) $f->getAttribute('reproducciones'),
                'personas' => (int) $f->getAttribute('personas'),
            ])
            ->all());
    }
}
