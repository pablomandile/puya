<?php

namespace Database\Factories;

use App\Models\Album;
use App\Models\Pista;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Una pista sin archivo detrás: para los tests que no reproducen nada.
 *
 * @extends Factory<Pista>
 */
class PistaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'album_id' => Album::factory(),
            'titulo' => fake()->sentence(3, false),
            'interprete' => fake()->name(),
            'numero' => fake()->numberBetween(1, 15),
            'disco' => 1,
            'duracion_seg' => fake()->numberBetween(120, 360),
            'bitrate' => 320,
            'tamanio' => fake()->numberBetween(3_000_000, 12_000_000),
            'archivo' => 'audio/0/'.Str::ulid().'.mp3',
            'nombre_original' => fake()->word().'.mp3',
            'hash' => sha1(Str::random(40)),
            'tags' => [],
        ];
    }
}
