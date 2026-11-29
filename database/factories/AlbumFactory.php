<?php

namespace Database\Factories;

use App\Models\Album;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Album>
 */
class AlbumFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $titulo = fake()->unique()->sentence(3, false);
        $interprete = fake()->name();

        return [
            'titulo' => $titulo,
            'interprete' => $interprete,
            'clave' => Album::claveDe($titulo, $interprete),
            'anio' => fake()->numberBetween(1970, 2025),
            'genero' => fake()->randomElement(['Folklore', 'Tango', 'Rock', 'Jazz']),
            'revisar' => false,
        ];
    }
}
