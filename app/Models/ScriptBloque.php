<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una playlist copiada dentro de un script, con su título.
 *
 * @property int $id
 * @property int $script_id
 * @property int|null $playlist_id
 * @property string $titulo
 * @property int $posicion
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['script_id', 'playlist_id', 'titulo', 'posicion'])]
class ScriptBloque extends Model
{
    protected $table = 'script_bloques';

    protected function casts(): array
    {
        return ['posicion' => 'integer'];
    }

    /** @return BelongsTo<Script, $this> */
    public function script(): BelongsTo
    {
        return $this->belongsTo(Script::class);
    }

    /** @return HasMany<ScriptLinea, $this> */
    public function lineas(): HasMany
    {
        return $this->hasMany(ScriptLinea::class, 'bloque_id')->orderBy('posicion')->orderBy('id');
    }
}
