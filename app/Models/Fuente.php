<?php

namespace App\Models;

use App\Nube\Lectores\LectorDeNube;
use App\Nube\Lectores\LectorLocal;
use App\Nube\Lectores\LectorRclone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use RuntimeException;

/**
 * Una nube de donde se importan álbumes: un remoto de rclone con su carpeta
 * («onedrive:Tarpa») o, en desarrollo, una carpeta del disco.
 *
 * @property int $id
 * @property string $nombre
 * @property string $tipo
 * @property string $ruta
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['nombre', 'tipo', 'ruta'])]
class Fuente extends Model
{
    public const TIPO_RCLONE = 'rclone';

    public const TIPO_LOCAL = 'local';

    protected $table = 'fuentes';

    protected static function booted(): void
    {
        /*
         * Sus álbumes se van del catálogo con ella. Uno por uno y no en cascada
         * por la base: así cada álbum borra las copias que tenía en el servidor.
         * En la nube no se toca nada.
         */
        static::deleting(function (Fuente $fuente) {
            $fuente->albums()->each(fn (Album $album) => $album->delete());
        });
    }

    /** @return HasMany<Album, $this> */
    public function albums(): HasMany
    {
        return $this->hasMany(Album::class);
    }

    public function lector(): LectorDeNube
    {
        if ($this->tipo !== self::TIPO_LOCAL) {
            return app(LectorRclone::class);
        }

        // Una carpeta del disco sólo en desarrollo, aunque la fila exista en la base.
        if (app()->isProduction()) {
            throw new RuntimeException('Las carpetas locales no se pueden usar en producción.');
        }

        return app(LectorLocal::class);
    }
}
