<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un cambio en una playlist, para deshacerlo y rehacerlo: cómo estaba antes
 * y cómo quedó (ver Playlist::estado()).
 *
 * @property int $id
 * @property int $playlist_id
 * @property int|null $user_id
 * @property string $descripcion
 * @property array<string, mixed> $antes
 * @property array<string, mixed> $despues
 * @property bool $deshecho
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['playlist_id', 'user_id', 'descripcion', 'antes', 'despues', 'deshecho'])]
class PlaylistCambio extends Model
{
    protected function casts(): array
    {
        return ['antes' => 'array', 'despues' => 'array', 'deshecho' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Playlist, $this> */
    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }
}
