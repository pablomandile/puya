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
 * Un tema puede ser sólo un tramo del archivo (desde_seg / hasta_seg): una
 * parte de un tema que se dividió para meter una pausa en el medio. Null es
 * «desde el principio» o «hasta el final».
 *
 * @property int $id
 * @property int $playlist_id
 * @property int|null $bloque_id
 * @property int|null $pista_id
 * @property int|null $desde_seg
 * @property int|null $hasta_seg
 * @property int|null $pausa_seg
 * @property string|null $pausa_nota
 * @property int $posicion
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['playlist_id', 'bloque_id', 'pista_id', 'desde_seg', 'hasta_seg', 'pausa_seg', 'pausa_nota', 'posicion'])]
class PlaylistItem extends Model
{
    protected function casts(): array
    {
        return ['bloque_id' => 'integer', 'posicion' => 'integer', 'pausa_seg' => 'integer', 'desde_seg' => 'integer', 'hasta_seg' => 'integer'];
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

    /** Es una parte de un tema (un tramo), no el tema entero. */
    public function esParte(): bool
    {
        return $this->desde_seg !== null || $this->hasta_seg !== null;
    }

    /** Dónde arranca, en el archivo. */
    public function inicio(): int
    {
        return (int) $this->desde_seg;
    }

    /** Dónde termina, en el archivo. */
    public function fin(): int
    {
        return (int) ($this->hasta_seg ?? $this->pista?->duracion_seg);
    }

    /** Lo que dura: la pausa, o el tramo del tema que suena. */
    public function duracion(): int
    {
        return $this->esPausa() ? (int) $this->pausa_seg : max(0, $this->fin() - $this->inicio());
    }

    /** @return BelongsTo<Pista, $this> */
    public function pista(): BelongsTo
    {
        return $this->belongsTo(Pista::class);
    }
}
