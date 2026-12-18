<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PistaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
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
 * @property bool $en_server
 * @property bool $en_nube
 * @property string|null $ruta_en_nube
 * @property string $nombre_original
 * @property string $hash
 * @property array<string, mixed>|null $tags
 * @property CarbonImmutable|null $tags_editados_en
 * @property CarbonImmutable|null $tags_leidos_en
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'album_id', 'titulo', 'interprete', 'compositor', 'numero', 'disco', 'anio', 'genero',
    'duracion_seg', 'bitrate', 'tamanio', 'archivo', 'nombre_original', 'hash', 'tags',
    'en_server', 'en_nube', 'ruta_en_nube', 'tags_leidos_en',
])]
class Pista extends Model
{
    /** @use HasFactory<PistaFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::deleting(function (Pista $pista) {
            Storage::disk('local')->delete([$pista->archivo, $pista->archivoTemporal()]);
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
            'tags_leidos_en' => 'datetime',
            'en_server' => 'boolean',
            'en_nube' => 'boolean',
        ];
    }

    /** @return BelongsTo<Album, $this> */
    public function album(): BelongsTo
    {
        return $this->belongsTo(Album::class);
    }

    /**
     * Las que puede escuchar: las de álbumes habilitados en el lugar donde está
     * (el superadmin, todas).
     *
     * @param  Builder<Pista>  $query
     */
    public function scopeEscuchablesPara(Builder $query, User $usuario): void
    {
        if ($usuario->esSuperadmin()) {
            return;
        }

        $query->whereIn($this->qualifyColumn('album_id'), Album::query()->visiblesPara($usuario)->select('albums.id'));
    }

    public function esEscuchablePara(User $usuario): bool
    {
        return $usuario->esSuperadmin() || $this->album->esVisiblePara($usuario);
    }

    /** Hay que traerla de la nube antes de poder escucharla. */
    public function soloEnLaNube(): bool
    {
        return $this->en_nube && ! $this->estaEnElServer();
    }

    /**
     * Si el archivo está en el disco. Se pregunta al disco y no a `en_server`:
     * alguien puede haber borrado la carpeta a mano.
     */
    public function estaEnElServer(): bool
    {
        return Storage::disk('local')->exists($this->archivo);
    }

    public function rutaEnElServer(): string
    {
        return Storage::disk('local')->path($this->archivo);
    }

    /**
     * Dónde va la copia temporal: una pista que está sólo en la nube y se trae
     * nada más que para que alguien la descargue. No cuenta como «en el
     * servidor» y se borra apenas se descargó.
     */
    public function archivoTemporal(): string
    {
        return "temporal/pista-{$this->id}.mp3";
    }

    public function tieneTemporal(): bool
    {
        return Storage::disk('local')->exists($this->archivoTemporal());
    }

    /**
     * El archivo de donde servir el audio: el del catálogo si está, si no la
     * copia temporal. null si no hay ninguno de los dos (está sólo en la nube).
     */
    public function archivoParaServir(): ?string
    {
        if ($this->estaEnElServer()) {
            return $this->rutaEnElServer();
        }

        return $this->tieneTemporal() ? Storage::disk('local')->path($this->archivoTemporal()) : null;
    }

    /** "01 - Zamba de mi esperanza.mp3", sin caracteres que un sistema de archivos rechace. */
    public function nombreParaDescargar(bool $conDisco = false): string
    {
        $numero = $this->numero ? str_pad((string) $this->numero, 2, '0', STR_PAD_LEFT).' - ' : '';
        $disco = $conDisco && $this->disco ? $this->disco.'-' : '';
        $titulo = trim((string) preg_replace('~[\\\\/:*?"<>|\x00-\x1f]+~u', '-', $this->titulo), ' .-');

        return $disco.$numero.($titulo !== '' ? $titulo : 'pista-'.$this->id).'.mp3';
    }
}
