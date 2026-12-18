<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LugarFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * Un Centro o un Anexo. Los admins le habilitan álbumes, playlists y scripts,
 * y quien pertenece a él los ve.
 *
 * @property int $id
 * @property string $nombre
 * @property string $tipo
 * @property string|null $logo
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['nombre', 'tipo'])]
class Lugar extends Model
{
    /** @use HasFactory<LugarFactory> */
    use HasFactory;

    public const TIPO_CENTRO = 'centro';

    public const TIPO_ANEXO = 'anexo';

    /** @var list<string> */
    public const TIPOS = [self::TIPO_CENTRO, self::TIPO_ANEXO];

    protected $table = 'lugares';

    protected static function booted(): void
    {
        // Sin el lugar, su logo no le sirve a nadie.
        static::deleted(function (Lugar $lugar) {
            if ($lugar->logo) {
                Storage::disk('local')->delete($lugar->logo);
            }
        });
    }

    /**
     * La URL del logo, con la fecha del lugar: se cachea fuerte y cambia sola
     * al subir otro. Null si no tiene.
     */
    public function urlLogo(): ?string
    {
        if (! $this->logo) {
            return null;
        }

        return route('lugares.logo', $this).'?v='.$this->updated_at?->getTimestamp();
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('rol');
    }

    /** @return BelongsToMany<Album, $this> */
    public function albums(): BelongsToMany
    {
        return $this->belongsToMany(Album::class);
    }

    /** @return BelongsToMany<Playlist, $this> */
    public function playlists(): BelongsToMany
    {
        return $this->belongsToMany(Playlist::class);
    }

    /** @return BelongsToMany<Carpeta, $this> */
    public function carpetas(): BelongsToMany
    {
        return $this->belongsToMany(Carpeta::class);
    }

    /** @return BelongsToMany<Script, $this> */
    public function scripts(): BelongsToMany
    {
        return $this->belongsToMany(Script::class);
    }

    /**
     * Para los selectores: los Centros primero y después los Anexos, cada
     * grupo por nombre.
     *
     * @return list<array{id: int, nombre: string, tipo: string, logo: string|null}>
     */
    public static function paraElegir(): array
    {
        return array_values(self::query()
            ->orderByRaw('tipo = ? desc', [self::TIPO_CENTRO])
            ->orderBy('nombre')
            ->get()
            ->map(fn (Lugar $l) => $l->paraLaVista())
            ->all());
    }

    /**
     * Lo que necesita el frontend de un lugar (el tipo Lugar de types/lugares.ts).
     *
     * @return array{id: int, nombre: string, tipo: string, logo: string|null}
     */
    public function paraLaVista(): array
    {
        return ['id' => $this->id, 'nombre' => $this->nombre, 'tipo' => $this->tipo, 'logo' => $this->urlLogo()];
    }
}
