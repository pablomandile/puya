<?php

namespace App\Models;

use App\Scripts\ScriptEnTexto;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un tema copiado en un script: el texto, tal como estaba al copiarlo, y su
 * comentario. También puede ser una pausa (es_pausa), con su duración, o una
 * parte de un tema (desde_seg / hasta_seg: el tramo del archivo que suena).
 *
 * @property int $id
 * @property int $bloque_id
 * @property int $posicion
 * @property int|null $pista_id
 * @property int|null $desde_seg
 * @property int|null $hasta_seg
 * @property bool $es_pausa
 * @property string $titulo
 * @property string|null $interprete
 * @property string|null $album
 * @property int|null $duracion_seg
 * @property string|null $comentario
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['bloque_id', 'posicion', 'pista_id', 'desde_seg', 'hasta_seg', 'es_pausa', 'titulo', 'interprete', 'album', 'duracion_seg', 'comentario'])]
class ScriptLinea extends Model
{
    protected $table = 'script_lineas';

    protected function casts(): array
    {
        return ['posicion' => 'integer', 'duracion_seg' => 'integer', 'es_pausa' => 'boolean', 'desde_seg' => 'integer', 'hasta_seg' => 'integer'];
    }

    /** @return BelongsTo<ScriptBloque, $this> */
    public function bloque(): BelongsTo
    {
        return $this->belongsTo(ScriptBloque::class, 'bloque_id');
    }

    /**
     * Si es una parte de un tema: el tramo del archivo, «12:30–20:40». Si
     * llega hasta el final, el final se saca de lo que dura.
     */
    public function tramo(): ?string
    {
        if ($this->es_pausa || ($this->desde_seg === null && $this->hasta_seg === null)) {
            return null;
        }

        $desde = (int) $this->desde_seg;
        $hasta = $this->hasta_seg ?? $desde + (int) $this->duracion_seg;

        return ScriptEnTexto::duracion($desde).'–'.ScriptEnTexto::duracion($hasta);
    }

    /** @return BelongsTo<Pista, $this> */
    public function pista(): BelongsTo
    {
        return $this->belongsTo(Pista::class);
    }
}
