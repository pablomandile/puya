<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LugarFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Un Centro o un Anexo. Los admins le habilitan álbumes, playlists y scripts,
 * y quien pertenece a él los ve.
 *
 * @property int $id
 * @property string $nombre
 * @property string $tipo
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

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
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

    /** @return BelongsToMany<Script, $this> */
    public function scripts(): BelongsToMany
    {
        return $this->belongsToMany(Script::class);
    }

    /**
     * Para los selectores: los Centros primero y después los Anexos, cada
     * grupo por nombre.
     *
     * @return list<array{id: int, nombre: string, tipo: string}>
     */
    public static function paraElegir(): array
    {
        return array_values(self::query()
            ->orderByRaw('tipo = ? desc', [self::TIPO_CENTRO])
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'tipo'])
            ->map(fn (Lugar $l) => ['id' => $l->id, 'nombre' => $l->nombre, 'tipo' => $l->tipo])
            ->all());
    }
}
