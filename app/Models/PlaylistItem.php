<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un ítem de una playlist (con id propio: el mismo tema puede estar dos veces).
 *
 * Es un tema (pista_id) o una pausa (pausa_seg): un silencio de la duración
 * que se eligió, sin archivo de audio, con una nota opcional (pausa_nota).
 *
 * @property int $id
 * @property int $playlist_id
 * @property int|null $pista_id
 * @property int|null $pausa_seg
 * @property string|null $pausa_nota
 * @property int $posicion
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['playlist_id', 'pista_id', 'pausa_seg', 'pausa_nota', 'posicion'])]
class PlaylistItem extends Model
{
    protected function casts(): array
    {
        return ['posicion' => 'integer', 'pausa_seg' => 'integer'];
    }

    /** @return BelongsTo<Playlist, $this> */
    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }

    public function esPausa(): bool
    {
        return $this->pista_id === null;
    }

    /** Lo que dura: el tema o la pausa. */
    public function duracion(): int
    {
        return (int) ($this->esPausa() ? $this->pausa_seg : $this->pista?->duracion_seg);
    }

    /** @return BelongsTo<Pista, $this> */
    public function pista(): BelongsTo
    {
        return $this->belongsTo(Pista::class);
    }
}
