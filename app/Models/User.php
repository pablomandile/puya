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
 * @property bool $superadmin
 * @property string $estado
 * @property int|null $aprobado_por
 * @property CarbonImmutable|null $aprobado_en
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'google_id', 'avatar_url', 'estado'])]
#[Hidden(['password', 'remember_token', 'google_id'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /*
     * El rol es de cada lugar al que pertenece (la columna rol de lugar_user):
     * al entrar, la persona dice en qué lugar está y toma el rol de ahí. En un
     * Anexo siempre es coordinador. Lo global es del superadmin (la columna
     * superadmin), que ve todo sin importar el lugar.
     */

    /** En su Centro: qué se ve ahí y quién está, y edita lo que se ve ahí. */
    public const ROL_ADMIN = 'admin';

    /** Escucha lo habilitado en el lugar y arma sus propias playlists y scripts. */
    public const ROL_COORDINADOR = 'coordinador';

    /** Lo mismo que un coordinador, y además edita las playlists y scripts de otros que se ven en el lugar. */
    public const ROL_EDITOR = 'editor';

    /** @var list<string> */
    public const ROLES = [self::ROL_COORDINADOR, self::ROL_EDITOR, self::ROL_ADMIN];

    /**
     * El lugar donde dice que está ahora (lo pone el middleware LugarActual
     * con lo de la sesión). No se guarda: es de este pedido.
     */
    public ?Lugar $lugarActual = null;

    /** Su rol en el lugar actual. */
    public string $rolActual = self::ROL_COORDINADOR;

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
            'superadmin' => 'boolean',
        ];
    }

    /** El catálogo, la nube, los lugares, las cuentas: todo, y ve todo. */
    public function esSuperadmin(): bool
    {
        return $this->superadmin && $this->estaAprobado();
    }

    /**
     * Administra el lugar donde está ahora: el superadmin, o quien es admin
     * del Centro que eligió.
     */
    public function esAdmin(): bool
    {
        return $this->esSuperadmin() || $this->esAdminDelLugar();
    }

    /** Admin del Centro donde está ahora (sin contar al superadmin). */
    public function esAdminDelLugar(): bool
    {
        return $this->estaAprobado()
            && $this->lugarActual?->tipo === Lugar::TIPO_CENTRO
            && $this->rolActual === self::ROL_ADMIN;
    }

    /**
     * Editor o admin donde está ahora (o superadmin): edita las playlists y
     * scripts de otros que se ven ahí, y guarda álbumes sin conexión.
     */
    public function esEditor(): bool
    {
        if ($this->esSuperadmin()) {
            return true;
        }

        return $this->estaAprobado()
            && $this->lugarActual?->tipo === Lugar::TIPO_CENTRO
            && in_array($this->rolActual, [self::ROL_EDITOR, self::ROL_ADMIN], true);
    }

    /** Guardar álbumes en el dispositivo para escucharlos sin conexión. */
    public function puedeGuardarSinConexion(): bool
    {
        return $this->esEditor();
    }

    /**
     * Para este pedido: dónde está y con qué rol. En un Anexo, coordinador
     * aunque la membresía diga otra cosa.
     */
    public function establecerLugar(?Lugar $lugar, ?string $rol = null): void
    {
        $this->lugarActual = $lugar;
        $this->rolActual = $lugar !== null && $lugar->tipo === Lugar::TIPO_CENTRO && in_array($rol, self::ROLES, true)
            ? $rol
            : self::ROL_COORDINADOR;
    }

    /**
     * Los lugares cuyo contenido maneja: null son todos (superadmin); si no,
     * el Centro donde es admin ahora, o ninguno.
     *
     * @return list<int>|null
     */
    public function lugaresQueAdministra(): ?array
    {
        if ($this->esSuperadmin()) {
            return null;
        }

        return $this->esAdminDelLugar() && $this->lugarActual !== null ? [$this->lugarActual->id] : [];
    }

    /** Si administra ese lugar (el superadmin, todos). */
    public function administraElLugar(Lugar|int $lugar): bool
    {
        $administra = $this->lugaresQueAdministra();
        $id = $lugar instanceof Lugar ? $lugar->id : $lugar;

        return $administra === null || in_array($id, $administra, true);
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

        $this->superadmin = true;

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
        return $this->belongsToMany(Lugar::class)->withPivot('rol');
    }

    /**
     * Los lugares a los que pertenece. No se guarda en memoria: un admin puede
     * cambiarlos en el medio y la respuesta tiene que ser la de ahora.
     *
     * @return list<int>
     */
    public function idsDeLugares(): array
    {
        return array_values(array_map(intval(...), $this->lugares()->pluck('lugares.id')->all()));
    }

    /**
     * Los lugares cuyo contenido ve ahora: el que eligió al entrar. Sin lugar
     * elegido, ninguno (ve sólo lo suyo).
     *
     * @return list<int>
     */
    public function idsDeLugaresQueVe(): array
    {
        return $this->lugarActual !== null ? [$this->lugarActual->id] : [];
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
    public function scopeSuperadmins(Builder $query): void
    {
        $query->where('superadmin', true)->where('estado', self::ESTADO_APROBADO);
    }
}
