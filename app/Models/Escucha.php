<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una vez que sonó un tema: quién, desde dónde, de qué playlist y cuánto se
 * escuchó de verdad (adelantar no suma). La actualiza el reproductor mientras
 * suena, con la misma `clave`.
 *
 * Para las estadísticas, una «reproducción» es una escucha de por lo menos
 * REPRODUCCION segundos: lo que se salteó enseguida no cuenta como escuchado,
 * pero sus segundos sí suman a las horas.
 *
 * @property int $id
 * @property string $clave
 * @property int $user_id
 * @property int|null $lugar_id
 * @property int|null $pista_id
 * @property int|null $album_id
 * @property int|null $playlist_id
 * @property int $segundos
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['clave', 'user_id', 'lugar_id', 'pista_id', 'album_id', 'playlist_id', 'segundos'])]
class Escucha extends Model
{
    /** Desde cuántos segundos escuchados cuenta como una reproducción. */
    public const REPRODUCCION = 30;

    protected function casts(): array
    {
        return ['segundos' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
