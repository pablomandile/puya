<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un día en que una persona entró a Puya, desde un lugar (null: sin lugar,
 * como el superadmin). `primera` y `ultima`: cuándo se la vio ese día.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $lugar_id
 * @property CarbonImmutable $fecha
 * @property CarbonImmutable $primera
 * @property CarbonImmutable $ultima
 */
#[Fillable(['user_id', 'lugar_id', 'fecha', 'primera', 'ultima'])]
class Visita extends Model
{
    /** Los días se cortan a la medianoche de acá, no de UTC. */
    public const ZONA = 'America/Argentina/Buenos_Aires';

    public $timestamps = false;

    protected function casts(): array
    {
        return ['fecha' => 'immutable_date', 'primera' => 'immutable_datetime', 'ultima' => 'immutable_datetime'];
    }
}
