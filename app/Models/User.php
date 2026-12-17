<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $google_id
 * @property string|null $avatar_url
 * @property string $rol
 * @property string $estado
 * @property int|null $aprobado_por
 * @property CarbonImmutable|null $aprobado_en
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'google_id', 'avatar_url', 'rol', 'estado'])]
#[Hidden(['remember_token', 'google_id'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROL_ADMIN = 'admin';

    public const ROL_USUARIO = 'usuario';

    /**
     * Arma los scripts y edita cualquier playlist. Subir CDs, la nube y los
     * usuarios siguen siendo sólo de los admins.
     */
    public const ROL_EDITOR = 'editor';

    /** @var list<string> */
    public const ROLES = [self::ROL_USUARIO, self::ROL_EDITOR, self::ROL_ADMIN];

    /** Entró con Google y espera que un admin lo habilite. */
    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_APROBADO = 'aprobado';

    /** Un admin le cortó el acceso. Sigue existiendo para que no vuelva a quedar pendiente. */
    public const ESTADO_BLOQUEADO = 'bloqueado';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'aprobado_en' => 'datetime',
        ];
    }

    public function esAdmin(): bool
    {
        return $this->rol === self::ROL_ADMIN && $this->estaAprobado();
    }

    /** Editor o admin: arma scripts y edita cualquier playlist. */
    public function esEditor(): bool
    {
        return in_array($this->rol, [self::ROL_EDITOR, self::ROL_ADMIN], true) && $this->estaAprobado();
    }

    public function estaAprobado(): bool
    {
        return $this->estado === self::ESTADO_APROBADO;
    }

    /** @return BelongsTo<User, $this> */
    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    /** @return HasMany<Playlist, $this> */
    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    /**
     * Los temas de playlists que este oyente desmarcó para sí.
     *
     * @return BelongsToMany<PlaylistItem, $this>
     */
    public function desmarcados(): BelongsToMany
    {
        return $this->belongsToMany(PlaylistItem::class, 'items_desmarcados')->withPivot('created_at');
    }

    /** @param  Builder<User>  $query */
    public function scopeAdmins(Builder $query): void
    {
        $query->where('rol', self::ROL_ADMIN)->where('estado', self::ESTADO_APROBADO);
    }
}
