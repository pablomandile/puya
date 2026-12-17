<?php

namespace App\Models;

use App\Models\Concerns\SeHabilitaEnLugares;
use Carbon\CarbonImmutable;
use Database\Factories\PlaylistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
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
 * @property string $nombre
 * @property string|null $descripcion
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'nombre', 'descripcion'])]
class Playlist extends Model
{
    /** @use HasFactory<PlaylistFactory> */
    use HasFactory, SeHabilitaEnLugares;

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

    /** Su dueño, un admin, o un editor que la puede ver. */
    public function laPuedeEditar(?User $user): bool
    {
        if ($user === null || ! $user->estaAprobado()) {
            return false;
        }

        return $user->id === $this->user_id
            || $user->esAdmin()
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

            $orden = $this->items()->whereKeyNot($pausa->id)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $donde = $despuesDe === null ? false : array_search($despuesDe->id, $orden, true);
            array_splice($orden, $donde === false ? count($orden) : $donde + 1, 0, [$pausa->id]);

            foreach ($orden as $i => $id) {
                PlaylistItem::query()->whereKey($id)->update(['posicion' => $i + 1]);
            }

            $this->touch();

            return $pausa->refresh();
        });
    }
}
