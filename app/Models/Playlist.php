<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PlaylistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una playlist. Todas son públicas: cualquier aprobado la ve y la escucha; la
 * edita su dueño, un editor o un admin.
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
    use HasFactory;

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

    /** Su dueño, un editor o un admin. */
    public function laPuedeEditar(?User $user): bool
    {
        return $user !== null && ($user->id === $this->user_id || $user->esEditor());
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
}
