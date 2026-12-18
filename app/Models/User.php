<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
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
 * @property string|null $password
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
#[Fillable(['name', 'email', 'password', 'google_id', 'avatar_url', 'rol', 'estado'])]
#[Hidden(['password', 'remember_token', 'google_id'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Todo: el catálogo, la nube, los usuarios, los lugares y qué se ve en cada uno. */
    public const ROL_ADMIN = 'admin';

    /** Escucha lo habilitado en sus lugares y arma sus propias playlists y scripts. */
    public const ROL_COORDINADOR = 'coordinador';

    /** Lo mismo que un coordinador, y además edita las playlists y scripts de otros que puede ver. */
    public const ROL_EDITOR = 'editor';

    /** @var list<string> */
    public const ROLES = [self::ROL_COORDINADOR, self::ROL_EDITOR, self::ROL_ADMIN];

    /** Se registró y espera que un admin lo habilite. */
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
            'password' => 'hashed',
        ];
    }

    public function esAdmin(): bool
    {
        return $this->rol === self::ROL_ADMIN && $this->estaAprobado();
    }

    /** Editor o admin: edita las playlists y scripts de otros que puede ver. */
    public function esEditor(): bool
    {
        return in_array($this->rol, [self::ROL_EDITOR, self::ROL_ADMIN], true) && $this->estaAprobado();
    }

    public function estaAprobado(): bool
    {
        return $this->estado === self::ESTADO_APROBADO;
    }

    /**
     * Los emails de ADMIN_EMAILS entran aprobados y como admins. Manda siempre,
     * también sobre una cuenta que ya existía: es la forma de recuperar el
     * acceso si alguien bloqueó o le sacó el rol al único admin.
     *
     * SÓLO con el email confirmado (por Google o por el link del mail): si no,
     * cualquiera se registraría con el email del admin y lo sería. No guarda.
     */
    public function aplicarAdminEmails(): void
    {
        if ($this->email_verified_at === null
            || ! in_array(mb_strtolower($this->email), config('puya.admin_emails'), strict: true)) {
            return;
        }

        $this->rol = self::ROL_ADMIN;

        if (! $this->estaAprobado()) {
            $this->estado = self::ESTADO_APROBADO;
            $this->aprobado_en = now();
        }
    }

    /** @return BelongsTo<User, $this> */
    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    /** @return BelongsToMany<Lugar, $this> */
    public function lugares(): BelongsToMany
    {
        return $this->belongsToMany(Lugar::class);
    }

    /**
     * Los lugares a los que pertenece, para filtrar lo que ve. No se guarda en
     * memoria: un admin puede cambiarlos en el medio y la respuesta tiene que
     * ser la de ahora.
     *
     * @return list<int>
     */
    public function idsDeLugares(): array
    {
        return array_values(array_map(intval(...), $this->lugares()->pluck('lugares.id')->all()));
    }

    /** @return HasMany<Playlist, $this> */
    public function playlists(): HasMany
    {
        return $this->hasMany(Playlist::class);
    }

    /** @return HasMany<Carpeta, $this> */
    public function carpetas(): HasMany
    {
        return $this->hasMany(Carpeta::class);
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
