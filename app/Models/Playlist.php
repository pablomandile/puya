<?php

namespace App\Models;

use App\Models\Concerns\SeHabilitaEnLugares;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\PlaylistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Una playlist. La ven su dueño, los admins y quienes pertenecen a algún lugar
 * donde un admin la habilitó; la edita su dueño, un admin o un editor que la ve.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $carpeta_id
 * @property string $nombre
 * @property string|null $descripcion
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'carpeta_id', 'nombre', 'descripcion'])]
class Playlist extends Model
{
    /** @use HasFactory<PlaylistFactory> */
    use HasFactory, SeHabilitaEnLugares {
        SeHabilitaEnLugares::esVisiblePara as visiblePorSusLugares;
    }

    /** @return BelongsTo<Carpeta, $this> */
    public function carpeta(): BelongsTo
    {
        return $this->belongsTo(Carpeta::class);
    }

    /**
     * Una playlist suelta se ve en sus lugares; una que está en una carpeta,
     * donde se ve la carpeta (los lugares propios no cuentan: al entrar se
     * borran). Su dueño y el superadmin la ven siempre.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisiblesPara(Builder $query, User $usuario): void
    {
        if ($usuario->esSuperadmin()) {
            return;
        }

        $lugares = $usuario->idsDeLugaresQueVe();

        $query->where(function (Builder $w) use ($lugares, $usuario) {
            $w->where($this->qualifyColumn('user_id'), $usuario->id)
                ->orWhere(fn (Builder $suelta) => $suelta
                    ->whereNull($this->qualifyColumn('carpeta_id'))
                    ->whereHas('lugares', fn (Builder $l) => $l->whereIn('lugares.id', $lugares)))
                ->orWhereHas('carpeta', fn (Builder $c) => $c
                    ->where('carpetas.user_id', $usuario->id)
                    ->orWhereHas('lugares', fn (Builder $l) => $l->whereIn('lugares.id', $lugares)));
        });
    }

    public function esVisiblePara(User $usuario): bool
    {
        if ($this->carpeta_id === null) {
            return $this->visiblePorSusLugares($usuario);
        }

        if ($usuario->esSuperadmin() || $this->user_id === $usuario->id) {
            return true;
        }

        return $this->carpeta !== null && $this->carpeta->esVisiblePara($usuario);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<PlaylistItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PlaylistItem::class)->orderBy('posicion')->orderBy('id');
    }

    /**
     * El historial, para deshacer y rehacer.
     *
     * @return HasMany<PlaylistCambio, $this>
     */
    public function cambios(): HasMany
    {
        return $this->hasMany(PlaylistCambio::class);
    }

    /** Cuántos cambios se pueden deshacer, como mucho. Los más viejos se olvidan. */
    public const CAMBIOS_QUE_SE_RECUERDAN = 50;

    /** Los campos de un ítem que guarda la foto del historial (además del id). */
    private const CAMPOS_DE_UN_ITEM = ['pista_id', 'desde_seg', 'hasta_seg', 'pausa_seg', 'pausa_nota', 'posicion'];

    /**
     * Hace `$cambio` y lo anota en el historial (para deshacerlo) y en el
     * registro de actividad. Si al final la playlist quedó igual (ordenar sin
     * mover nada), no anota nada. Un cambio nuevo borra lo que se podía rehacer.
     *
     * @template T
     *
     * @param  Closure(): T  $cambio
     * @return T
     */
    public function cambiar(User $quien, string $descripcion, Closure $cambio): mixed
    {
        return DB::transaction(function () use ($quien, $descripcion, $cambio) {
            // De a uno: dos cambios a la vez sobre la misma playlist se ordenan acá.
            self::query()->whereKey($this->id)->lockForUpdate()->value('id');

            $antes = $this->estado();
            $resultado = $cambio();
            $despues = $this->estado();

            if ($antes === $despues) {
                return $resultado;
            }

            $this->cambios()->where('deshecho', true)->delete();
            $this->cambios()->create([
                'user_id' => $quien->id,
                'descripcion' => mb_substr($descripcion, 0, 255),
                'antes' => $antes,
                'despues' => $despues,
            ]);

            $limite = $this->cambios()->orderByDesc('id')->skip(self::CAMBIOS_QUE_SE_RECUERDAN)->value('id');
            if ($limite !== null) {
                $this->cambios()->where('id', '<=', $limite)->delete();
            }

            Actividad::registrar($quien, $this, $descripcion);

            return $resultado;
        });
    }

    /** El último cambio, el que deshace «Deshacer». */
    public function paraDeshacer(): ?PlaylistCambio
    {
        return $this->cambios()->with('user:id,name')->where('deshecho', false)->orderByDesc('id')->first();
    }

    /** El primer cambio deshecho, el que vuelve a hacer «Rehacer». */
    public function paraRehacer(): ?PlaylistCambio
    {
        return $this->cambios()->with('user:id,name')->where('deshecho', true)->orderBy('id')->first();
    }

    /**
     * Deshace el cambio `$id` (que tiene que ser el último): la playlist vuelve
     * a como estaba antes. Null si ya no es el último (alguien la cambió).
     */
    public function deshacer(User $quien, int $id): ?PlaylistCambio
    {
        return DB::transaction(function () use ($quien, $id) {
            self::query()->whereKey($this->id)->lockForUpdate()->value('id');

            $cambio = $this->paraDeshacer();
            if ($cambio === null || $cambio->id !== $id) {
                return null;
            }

            $this->restaurar($cambio->antes);
            $cambio->update(['deshecho' => true]);
            Actividad::registrar($quien, $this, "Deshizo «{$cambio->descripcion}»");

            return $cambio;
        });
    }

    /** Vuelve a hacer el cambio deshecho `$id`. Null si ya no es el que sigue. */
    public function rehacer(User $quien, int $id): ?PlaylistCambio
    {
        return DB::transaction(function () use ($quien, $id) {
            self::query()->whereKey($this->id)->lockForUpdate()->value('id');

            $cambio = $this->paraRehacer();
            if ($cambio === null || $cambio->id !== $id) {
                return null;
            }

            $this->restaurar($cambio->despues);
            $cambio->update(['deshecho' => false]);
            Actividad::registrar($quien, $this, "Rehízo «{$cambio->descripcion}»");

            return $cambio;
        });
    }

    /**
     * Una foto de la playlist: nombre, descripción, los ítems en orden y quién
     * tiene desmarcado cada uno (para que un tema quitado vuelva como estaba).
     *
     * @return array{nombre: string, descripcion: string|null, items: list<array{id: int, pista_id: int|null, desde_seg: int|null, hasta_seg: int|null, pausa_seg: int|null, pausa_nota: string|null, posicion: int}>, desmarcados: list<array{0: int, 1: int}>}
     */
    public function estado(): array
    {
        $playlist = self::query()->whereKey($this->id)->firstOrFail(['nombre', 'descripcion']);

        $items = array_values($this->items()->get(['id', ...self::CAMPOS_DE_UN_ITEM])->map(fn (PlaylistItem $i) => [
            'id' => $i->id,
            'pista_id' => $i->pista_id === null ? null : (int) $i->pista_id,
            'desde_seg' => $i->desde_seg,
            'hasta_seg' => $i->hasta_seg,
            'pausa_seg' => $i->pausa_seg,
            'pausa_nota' => $i->pausa_nota,
            'posicion' => $i->posicion,
        ])->all());

        $desmarcados = array_values(DB::table('items_desmarcados')
            ->whereIn('playlist_item_id', array_column($items, 'id'))
            ->orderBy('playlist_item_id')->orderBy('user_id')
            ->get(['user_id', 'playlist_item_id'])
            ->map(fn (object $d) => [(int) $d->user_id, (int) $d->playlist_item_id])
            ->all());

        return [
            'nombre' => $playlist->nombre,
            'descripcion' => $playlist->descripcion,
            'items' => $items,
            'desmarcados' => $desmarcados,
        ];
    }

    /**
     * Deja la playlist como dice `$estado` (una foto de estado()). Los ítems
     * que siguen están se actualizan; los que se habían quitado vuelven con su
     * mismo id (y desmarcados para quien los tenía así); los que sobran se
     * quitan. Un tema cuyo álbum se borró del catálogo no puede volver.
     *
     * @param  array<string, mixed>  $estado
     */
    private function restaurar(array $estado): void
    {
        /** @var list<array<string, mixed>> $filas */
        $filas = $estado['items'];
        $ids = array_map(fn (array $f) => (int) $f['id'], $filas);

        PlaylistItem::query()->where('playlist_id', $this->id)->whereNotIn('id', $ids)->delete();

        $existentes = PlaylistItem::query()->whereKey($ids)->get()->keyBy('id');
        $pistas = Pista::query()
            ->whereKey(array_values(array_filter(array_column($filas, 'pista_id'))))
            ->pluck('id')->flip();

        $ahora = now();
        $vuelven = [];

        foreach ($filas as $fila) {
            $datos = array_intersect_key($fila, array_flip(self::CAMPOS_DE_UN_ITEM));

            if ($fila['pista_id'] !== null && ! isset($pistas[$fila['pista_id']])) {
                continue;
            }

            $existente = $existentes[$fila['id']] ?? null;

            if ($existente !== null && (int) $existente->playlist_id === $this->id) {
                $existente->fill($datos);
                if ($existente->isDirty()) {
                    $existente->save();
                }
            } elseif ($existente === null) {
                PlaylistItem::query()->insert([
                    'id' => $fila['id'],
                    'playlist_id' => $this->id,
                    ...$datos,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ]);
                $vuelven[(int) $fila['id']] = true;
            }
        }

        /** @var list<array{0: int, 1: int}> $desmarcados */
        $desmarcados = array_values(array_filter($estado['desmarcados'], fn (array $d) => isset($vuelven[$d[1]])));
        $usuarios = User::query()->whereKey(array_unique(array_column($desmarcados, 0)))->pluck('id')->flip();

        DB::table('items_desmarcados')->insertOrIgnore(array_values(array_map(
            fn (array $d) => ['user_id' => $d[0], 'playlist_item_id' => $d[1], 'created_at' => $ahora],
            array_filter($desmarcados, fn (array $d) => isset($usuarios[$d[0]])),
        )));

        $this->forceFill(['nombre' => $estado['nombre'], 'descripcion' => $estado['descripcion']])->save();
        $this->touch();
    }

    /** Su dueño, el superadmin, o un editor o admin del lugar donde se ve. */
    /**
     * Una copia para $usuario, que queda como dueño: los mismos temas en el
     * mismo orden, con sus pausas, notas y partes, y lo que él tenía
     * desmarcado. Va a la misma carpeta si la puede editar; si no, suelta (y
     * privada, como toda playlist nueva). No copia los lugares: habilitarla es
     * cosa de un admin.
     */
    public function duplicarPara(User $usuario): self
    {
        return DB::transaction(function () use ($usuario) {
            $carpeta = $this->carpeta;

            $copia = self::query()->create([
                'user_id' => $usuario->id,
                'carpeta_id' => $carpeta !== null && $carpeta->laPuedeEditar($usuario) ? $carpeta->id : null,
                'nombre' => $this->nombreDeCopiaPara($usuario),
                'descripcion' => $this->descripcion,
            ]);

            $desmarcados = DB::table('items_desmarcados')
                ->where('user_id', $usuario->id)
                ->whereIn('playlist_item_id', $this->items()->select('id'))
                ->pluck('playlist_item_id')
                ->all();

            foreach ($this->items as $item) {
                $nuevo = $copia->items()->create($item->only([
                    'pista_id', 'desde_seg', 'hasta_seg', 'pausa_seg', 'pausa_nota', 'posicion',
                ]));

                if (in_array($item->id, $desmarcados, true)) {
                    DB::table('items_desmarcados')->insert([
                        'user_id' => $usuario->id,
                        'playlist_item_id' => $nuevo->id,
                        'created_at' => now(),
                    ]);
                }
            }

            return $copia;
        });
    }

    /** «Nombre copia»; si ya tiene una así, «Nombre copia 2», «copia 3»… */
    private function nombreDeCopiaPara(User $usuario): string
    {
        $suyas = self::query()->where('user_id', $usuario->id)->pluck('nombre')->all();

        for ($n = 1; ; $n++) {
            $sufijo = $n === 1 ? ' copia' : " copia {$n}";
            $nombre = mb_substr($this->nombre, 0, 100 - mb_strlen($sufijo)).$sufijo;

            if (! in_array($nombre, $suyas, true)) {
                return $nombre;
            }
        }
    }

    public function laPuedeEditar(?User $user): bool
    {
        if ($user === null || ! $user->estaAprobado()) {
            return false;
        }

        return $user->id === $this->user_id
            || $user->esSuperadmin()
            || ($user->esEditor() && $this->esVisiblePara($user));
    }

    /**
     * Suma temas al final, en el orden dado. El mismo tema puede quedar dos
     * veces: cada aparición es un ítem propio.
     *
     * @param  list<int>  $pistas
     */
    public function agregar(array $pistas): int
    {
        $posicion = (int) $this->items()->max('posicion');
        $ahora = now();
        $filas = [];

        // Con un foreach y no con fn(): la flecha copia $posicion y todas
        // quedarían con la misma.
        foreach ($pistas as $pista) {
            $filas[] = [
                'playlist_id' => $this->id,
                'pista_id' => $pista,
                'posicion' => ++$posicion,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        PlaylistItem::query()->insert($filas);

        $this->touch();

        return count($pistas);
    }

    /**
     * Copia al final ítems de otra playlist (o de ésta), en el orden dado y
     * tal cual: un tema entero, una parte con su tramo, o una pausa con su
     * nota. Devuelve cuántos temas y cuántas pausas.
     *
     * @param  iterable<PlaylistItem>  $items
     * @return array{temas: int, pausas: int}
     */
    public function copiarItems(iterable $items): array
    {
        $posicion = (int) $this->items()->max('posicion');
        $ahora = now();
        $filas = [];
        $cuenta = ['temas' => 0, 'pausas' => 0];

        foreach ($items as $item) {
            $filas[] = [
                ...$item->only(['pista_id', 'desde_seg', 'hasta_seg', 'pausa_seg', 'pausa_nota']),
                'playlist_id' => $this->id,
                'posicion' => ++$posicion,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
            $cuenta[$item->esPausa() ? 'pausas' : 'temas']++;
        }

        PlaylistItem::query()->insert($filas);
        $this->touch();

        return $cuenta;
    }

    /**
     * Agrega una pausa de `$segundos` (con una nota opcional) después de
     * `$despuesDe`, o al final. Se vuelven a numerar todas las posiciones, así
     * el orden queda limpio aunque hubiera huecos de ítems quitados.
     */
    public function agregarPausa(int $segundos, ?PlaylistItem $despuesDe = null, ?string $nota = null): PlaylistItem
    {
        return DB::transaction(function () use ($segundos, $despuesDe, $nota) {
            $pausa = $this->items()->create(['pausa_seg' => $segundos, 'pausa_nota' => $nota, 'posicion' => 0]);

            return $this->ponerDespues($pausa, $despuesDe);
        });
    }

    /**
     * Corta un tema en dos en el segundo `$en` del archivo: el ítem queda como
     * la primera parte y la segunda entra justo después. Quien tenía desmarcado
     * el tema, tiene desmarcadas las dos partes.
     */
    public function dividir(PlaylistItem $item, int $en): PlaylistItem
    {
        return DB::transaction(function () use ($item, $en) {
            $segunda = $this->items()->create([
                'pista_id' => $item->pista_id,
                'desde_seg' => $en,
                'hasta_seg' => $item->hasta_seg,
                'posicion' => 0,
            ]);

            $item->update(['hasta_seg' => $en]);

            DB::table('items_desmarcados')->insertUsing(
                ['user_id', 'playlist_item_id', 'created_at'],
                DB::table('items_desmarcados')
                    ->where('playlist_item_id', $item->id)
                    ->select('user_id', DB::raw((int) $segunda->id), 'created_at'),
            );

            return $this->ponerDespues($segunda, $item);
        });
    }

    /**
     * La parte que sigue a `$item` en el archivo (la misma pista, arrancando
     * donde ella termina), si está en la playlist.
     */
    public function continuacionDe(PlaylistItem $item): ?PlaylistItem
    {
        if ($item->esPausa() || $item->hasta_seg === null) {
            return null;
        }

        return $this->items()
            ->where('pista_id', $item->pista_id)
            ->where('desde_seg', $item->hasta_seg)
            ->whereKeyNot($item->id)
            ->first();
    }

    /**
     * Une una parte con la que la continúa: queda una sola, con el tramo de las
     * dos. Si eran las únicas partes, el tema vuelve a estar entero.
     */
    public function unir(PlaylistItem $item, PlaylistItem $continuacion): void
    {
        DB::transaction(function () use ($item, $continuacion) {
            $item->update(['hasta_seg' => $continuacion->hasta_seg]);
            $continuacion->delete();
            $this->touch();
        });
    }

    /**
     * Pone `$nuevo` después de `$despuesDe` (o al final) y vuelve a numerar todas
     * las posiciones, así el orden queda limpio aunque hubiera huecos de ítems
     * quitados.
     */
    private function ponerDespues(PlaylistItem $nuevo, ?PlaylistItem $despuesDe): PlaylistItem
    {
        $orden = $this->items()->whereKeyNot($nuevo->id)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        $donde = $despuesDe === null ? false : array_search($despuesDe->id, $orden, true);
        array_splice($orden, $donde === false ? count($orden) : $donde + 1, 0, [$nuevo->id]);

        foreach ($orden as $i => $id) {
            PlaylistItem::query()->whereKey($id)->update(['posicion' => $i + 1]);
        }

        $this->touch();

        return $nuevo->refresh();
    }
}
