<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un ajuste de toda la app, con su valor en JSON.
 *
 * @property string $clave
 * @property mixed $valor
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['clave', 'valor'])]
class Ajuste extends Model
{
    protected $table = 'ajustes';

    protected $primaryKey = 'clave';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['valor' => 'json'];
    }

    public static function leer(string $clave, mixed $porDefecto = null): mixed
    {
        return self::query()->find($clave)->valor ?? $porDefecto;
    }

    public static function guardar(string $clave, mixed $valor): void
    {
        self::query()->updateOrCreate(['clave' => $clave], ['valor' => $valor]);
    }
}
