<?php

namespace App\Models;

use App\Models\Concerns\SeHabilitaEnLugares;
use Carbon\CarbonImmutable;
use Database\Factories\ScriptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Un script: playlists copiadas en texto (un bloque por playlist), con un
 * comentario por tema y notas al principio y al final. Lo arma cualquiera; lo
 * ven su dueño, los admins y los lugares donde un admin lo habilitó, y lo edita
 * su dueño, un admin o un editor que lo ve.
 *
 * @property int $id
 * @property int $user_id
 * @property string $nombre
 * @property string|null $notas_inicio
 * @property string|null $notas_fin
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['user_id', 'nombre', 'notas_inicio', 'notas_fin'])]
class Script extends Model
{
    /** @use HasFactory<ScriptFactory> */
    use HasFactory, SeHabilitaEnLugares;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ScriptBloque, $this> */
    public function bloques(): HasMany
    {
        return $this->hasMany(ScriptBloque::class)->orderBy('posicion')->orderBy('id');
    }

    /** @return HasManyThrough<ScriptLinea, ScriptBloque, $this> */
    public function lineas(): HasManyThrough
    {
        return $this->hasManyThrough(ScriptLinea::class, ScriptBloque::class, 'script_id', 'bloque_id');
    }

    /** Su dueño, el superadmin, o un editor o admin del lugar donde se ve. */
    public function laPuedeEditar(?User $user): bool
    {
        if ($user === null || ! $user->estaAprobado()) {
            return false;
        }

        return $user->id === $this->user_id
            || $user->esSuperadmin()
            || ($user->esEditor() && $this->esVisiblePara($user));
    }

    /** El nombre para el archivo que se descarga, sin caracteres que un sistema de archivos rechace. */
    public function nombreDeArchivo(string $extension): string
    {
        $limpio = trim((string) preg_replace('~[\\\\/:*?"<>|\x00-\x1f]+~u', '-', $this->nombre), ' .-') ?: 'script';

        return "Script - {$limpio}.{$extension}";
    }
}
