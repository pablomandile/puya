<?php

namespace App\Models;

use App\Models\Concerns\SeHabilitaEnLugares;
use Carbon\CarbonImmutable;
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

        PlaylistItem::query()->insert(array_map(fn (int $pista) => [
            'playlist_id' => $this->id,
            'pista_id' => $pista,
            'posicion' => ++$posicion,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ], $pistas));

        $this->touch();

        return count($pistas);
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
