<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un bloque con nombre adentro de una playlist: lo que quedó al insertar un
 * grupo. Sus ítems (y los de los bloques que tiene adentro) van siempre
 * seguidos y se mueven juntos. No tiene posición propia: va donde están ellos.
 *
 * @property int $id
 * @property int $playlist_id
 * @property int|null $padre_id
 * @property string $nombre
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['playlist_id', 'padre_id', 'nombre'])]
class PlaylistBloque extends Model
{
    protected $table = 'playlist_bloques';

    /** @return BelongsTo<Playlist, $this> */
    public function playlist(): BelongsTo
    {
        return $this->belongsTo(Playlist::class);
    }
}
