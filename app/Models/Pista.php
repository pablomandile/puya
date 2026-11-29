<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PistaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Una canción de un CD.
 *
 * @property int $id
 * @property int $album_id
 * @property string $titulo
 * @property string|null $interprete
 * @property string|null $compositor
 * @property int|null $numero
 * @property int|null $disco
 * @property int|null $anio
 * @property string|null $genero
 * @property int|null $duracion_seg
 * @property int|null $bitrate
 * @property int $tamanio
 * @property string $archivo
 * @property string $nombre_original
 * @property string $hash
 * @property array<string, mixed>|null $tags
 * @property CarbonImmutable|null $tags_editados_en
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'album_id', 'titulo', 'interprete', 'compositor', 'numero', 'disco', 'anio', 'genero',
    'duracion_seg', 'bitrate', 'tamanio', 'archivo', 'nombre_original', 'hash', 'tags',
])]
class Pista extends Model
{
    /** @use HasFactory<PistaFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::deleting(function (Pista $pista) {
            Storage::disk('local')->delete($pista->archivo);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'disco' => 'integer',
            'anio' => 'integer',
            'duracion_seg' => 'integer',
            'bitrate' => 'integer',
            'tamanio' => 'integer',
            'tags' => 'array',
            'tags_editados_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Album, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    public function rutaEnElServer(): string
    {
        return Storage::disk('local')->path($this->archivo);
    }
}
