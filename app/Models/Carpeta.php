<?php

namespace App\Models;

use App\Models\Concerns\SeHabilitaEnLugares;
use Carbon\CarbonImmutable;
use Database\Factories\CarpetaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Una carpeta de playlists, como en iTunes: «Retiro de enero» con «Sesión 1»,
 * «Sesión 2»... adentro. No tiene temas propios ni se reproduce, y no hay
 * carpetas dentro de carpetas.
 *
 * Lo que se habilita en un lugar es la carpeta: con eso se ve todo lo de
 * adentro (ver Playlist::scopeVisiblesPara).
 *
 * @property int $id
 * @property int $user_id
 * @property string $nombre
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'nombre'])]
class Carpeta extends Model
{
    /** @use HasFactory<CarpetaFactory> */
    use HasFactory, SeHabilitaEnLugares;

    protected static function booted(): void
    {
        /*
         * Sus playlists quedan sueltas (la FK las suelta sola). Quedan privadas:
         * se veían por la carpeta, y soltarlas no las tiene que publicar.
         */
        static::deleting(function (Carpeta $carpeta) {
            DB::table('lugar_playlist')
                ->whereIn('playlist_id', $carpeta->playlists()->select('id'))
                ->delete();
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Playlist, $this> */
    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    /**
     * Sus playlists por nombre, en orden natural: «Sesión 2» antes que «Sesión 10».
     *
     * @return Collection<int, Playlist>
     */
    public function playlistsEnOrden(): Collection
    {
        return $this->playlists()->get()
            ->sortBy(fn (Playlist $p) => mb_strtolower($p->nombre), SORT_NATURAL)
            ->values();
    }

    /** Su dueño, un admin, o un editor que la puede ver (como una playlist). */
    public function laPuedeEditar(?User $user): bool
    {
        if ($user === null || ! $user->estaAprobado()) {
            return false;
        }

        return $user->id === $this->user_id
            || $user->esSuperadmin()
            || ($user->esEditor() && $this->esVisiblePara($user));
    }
}
