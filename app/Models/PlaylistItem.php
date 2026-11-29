<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un tema dentro de una playlist (con id propio: el mismo tema puede estar dos
 * veces).
 *
 * @property int $id
 * @property int $playlist_id
 * @property int $pista_id
 * @property int $posicion
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['playlist_id', 'pista_id', 'posicion'])]
class PlaylistItem extends Model
{
    protected function casts(): array
    {
        return ['posicion' => 'integer'];
    }

    /** @return BelongsTo<Playlist, $this> */
    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    /** @return BelongsTo<Pista, $this> */
    public function pista(): BelongsTo
    {
        return $this->belongsTo(Pista::class);
    }
}
