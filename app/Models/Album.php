<?php

namespace App\Models;

use App\Models\Concerns\SeHabilitaEnLugares;
use Carbon\CarbonImmutable;
use Database\Factories\AlbumFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Un CD.
 *
 * @property int $id
 * @property int|null $fuente_id
 * @property string|null $ruta_en_nube
 * @property string $titulo
 * @property string|null $interprete
 * @property string $clave
 * @property int|null $anio
 * @property string|null $genero
 * @property string|null $portada
 * @property string|null $portada_origen
 * @property bool $revisar
 * @property int|null $subido_por
 * @property string|null $lote
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['fuente_id', 'ruta_en_nube', 'titulo', 'interprete', 'clave', 'anio', 'genero', 'revisar', 'subido_por', 'lote'])]
class Album extends Model
{
    /** @use HasFactory<AlbumFactory> */
    use HasFactory, SeHabilitaEnLugares;

    /** Vino adentro de algún MP3. */
    public const PORTADA_EMBEBIDA = 'embebida';

    /** Una imagen de la carpeta del CD en la nube (cover.jpg, folder.jpg…). */
    public const PORTADA_CARPETA = 'carpeta';

    /** La subió un admin. Ninguna subida posterior la pisa. */
    public const PORTADA_MANUAL = 'manual';

    public const SE_VE_EN_OTROS_LUGARES = 'Este álbum también se ve en otros lugares: sólo el superadmin puede borrarlo.';

    protected $table = 'albums';

    protected static function booted(): void
    {
        /*
         * Los archivos se van con el álbum. Las pistas se borran en cascada en la
         * base, así que sus propios eventos no corren: por eso se borra la
         * carpeta entera desde acá.
         */
        static::deleting(function (Album $album) {
            Storage::disk('local')->deleteDirectory("audio/{$album->id}");

            if ($album->portada) {
                Storage::disk('local')->delete($album->portada);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'revisar' => 'boolean',
        ];
    }

    /**
     * Lo que identifica a un CD cuando sus pistas llegan de a una: título e
     * intérprete, sin mayúsculas ni espacios de más. Va hasheada porque los dos
     * campos juntos pueden pasar el largo de un índice único.
     */
    public static function claveDe(string $titulo, ?string $interprete): string
    {
        $normalizar = fn (?string $texto) => Str::of((string) $texto)->squish()->lower()->toString();

        return sha1($normalizar($titulo).'|'.$normalizar($interprete));
    }

    /** @return HasMany<Pista, $this> */
    public function pistas(): HasMany
    {
        return $this->hasMany(Pista::class)
            ->orderByRaw('coalesce(disco, 1)')
            ->orderByRaw('numero is null')
            ->orderBy('numero')
            ->orderBy('nombre_original');
    }

    /** @return BelongsTo<Fuente, $this> */
    public function fuente(): BelongsTo
    {
        return $this->belongsTo(Fuente::class);
    }

    /**
     * Borrarlo, o borrarle un tema: el superadmin siempre; el admin de un
     * Centro, sólo si el álbum no se ve en ningún otro lugar, porque borrarlo
     * se lo saca a todos.
     */
    public function loPuedeBorrar(User $usuario): bool
    {
        $administra = $usuario->lugaresQueAdministra();

        if ($administra === null) {
            return true;
        }

        return $this->esVisiblePara($usuario)
            && $this->lugares()->whereNotIn('lugares.id', $administra)->doesntExist();
    }

    /**
     * Un álbum nuevo se ve en todos los Centros desde que se crea (un admin
     * lo puede deshabilitar después). En los Anexos, se habilita a mano.
     */
    public function habilitarEnLosCentros(): void
    {
        $this->lugares()->syncWithoutDetaching(
            Lugar::query()->where('tipo', Lugar::TIPO_CENTRO)->pluck('id')->all(),
        );
    }

    public function esDeLaNube(): bool
    {
        return $this->fuente_id !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subido_por');
    }

    /** La URL de la carátula, con la fecha como versión para que el navegador no muestre una vieja. */
    public function urlPortada(): ?string
    {
        if (! $this->portada) {
            return null;
        }

        return route('albums.portada', $this).'?v='.$this->updated_at?->getTimestamp();
    }
}
