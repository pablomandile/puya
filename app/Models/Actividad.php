<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * Una línea del registro de cambios: quién, cuándo, sobre qué y qué hizo.
 * Lo lee el superadmin (Administración → Actividad).
 *
 * Lo que se tocó queda con su nombre de ese momento (`sujeto_nombre`): si
 * después se borra o se renombra, la línea se sigue entendiendo. La
 * descripción va sin el nombre ni la persona, que son columnas aparte:
 * «Agregó 3 temas», «Borró la carpeta».
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $lugar_id
 * @property string $sujeto_tipo
 * @property int|null $sujeto_id
 * @property string $sujeto_nombre
 * @property string $descripcion
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['user_id', 'lugar_id', 'sujeto_tipo', 'sujeto_id', 'sujeto_nombre', 'descripcion'])]
class Actividad extends Model
{
    protected $table = 'actividad';

    public const UPDATED_AT = null;

    /** Los tipos de cosas que se registran, con su nombre para el filtro. */
    public const TIPOS = [
        'playlist' => 'Playlists',
        'carpeta' => 'Carpetas',
        'script' => 'Scripts',
        'album' => 'Álbumes',
        'lugar' => 'Lugares',
        'usuario' => 'Usuarios',
        'nube' => 'Nube',
        'backup' => 'Backups',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Como registrar(), pero si la misma persona ya anotó lo mismo sobre lo
     * mismo hace menos de `$minutos`, no lo repite. Para lo que se guarda solo
     * mientras se escribe (las notas de un script): una línea por rato, no
     * una por tecla.
     */
    public static function registrarSinRepetir(User $quien, Model $sujeto, string $descripcion, int $minutos = 15): ?self
    {
        $reciente = self::query()
            ->where('user_id', $quien->id)
            ->where('sujeto_tipo', self::tipoDe($sujeto))
            ->where('sujeto_id', $sujeto->getKey())
            ->where('descripcion', $descripcion)
            ->where('created_at', '>=', now()->subMinutes($minutos))
            ->exists();

        return $reciente ? null : self::registrar($quien, $sujeto, $descripcion);
    }

    private static function tipoDe(Model $sujeto): string
    {
        return match (true) {
            $sujeto instanceof Playlist => 'playlist',
            $sujeto instanceof Carpeta => 'carpeta',
            $sujeto instanceof Script => 'script',
            $sujeto instanceof Album => 'album',
            $sujeto instanceof Lugar => 'lugar',
            $sujeto instanceof User => 'usuario',
            $sujeto instanceof Fuente => 'nube',
            default => throw new InvalidArgumentException('No se registra la actividad de '.$sujeto::class),
        };
    }

    /** Algo sobre un backup (hacerlo, borrarlo, restaurarlo): el sujeto es su archivo. */
    public static function registrarBackup(User $quien, string $archivo, string $descripcion): self
    {
        return self::query()->create([
            'user_id' => $quien->id,
            'lugar_id' => $quien->lugarActual?->id,
            'sujeto_tipo' => 'backup',
            'sujeto_id' => null,
            'sujeto_nombre' => mb_substr($archivo, 0, 255),
            'descripcion' => mb_substr($descripcion, 0, 500),
        ]);
    }

    /**
     * Anota que `$quien` hizo `$descripcion` sobre `$sujeto`.
     */
    public static function registrar(User $quien, Model $sujeto, string $descripcion): self
    {
        $tipo = self::tipoDe($sujeto);
        $nombre = match (true) {
            $sujeto instanceof Album => $sujeto->titulo,
            $sujeto instanceof User => $sujeto->name,
            default => $sujeto->getAttribute('nombre'),
        };

        return self::query()->create([
            'user_id' => $quien->id,
            // Desde dónde lo hizo (el superadmin no está en ningún lugar).
            'lugar_id' => $quien->lugarActual?->id,
            'sujeto_tipo' => $tipo,
            'sujeto_id' => $sujeto->getKey(),
            'sujeto_nombre' => mb_substr((string) $nombre, 0, 255),
            'descripcion' => mb_substr($descripcion, 0, 500),
        ]);
    }
}
