<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un tema copiado en un script: el texto, tal como estaba al copiarlo, y su
 * comentario. También puede ser una pausa (es_pausa), con su duración.
 *
 * @property int $id
 * @property int $bloque_id
 * @property int $posicion
 * @property int|null $pista_id
 * @property bool $es_pausa
 * @property string $titulo
 * @property string|null $interprete
 * @property string|null $album
 * @property int|null $duracion_seg
 * @property string|null $comentario
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['bloque_id', 'posicion', 'pista_id', 'es_pausa', 'titulo', 'interprete', 'album', 'duracion_seg', 'comentario'])]
class ScriptLinea extends Model
{
    protected $table = 'script_lineas';

    protected function casts(): array
    {
        return ['posicion' => 'integer', 'duracion_seg' => 'integer', 'es_pausa' => 'boolean'];
    }

    /** @return BelongsTo<ScriptBloque, $this> */
    public function bloque(): BelongsTo
    {
        return $this->belongsTo(ScriptBloque::class, 'bloque_id');
    }

    /** @return BelongsTo<Pista, $this> */
    public function pista(): BelongsTo
    {
        return $this->belongsTo(Pista::class);
    }
}
