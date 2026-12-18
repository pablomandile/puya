<?php

namespace Database\Factories;

use App\Models\Carpeta;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Carpeta>
 */
class CarpetaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'nombre' => fake()->words(2, true),
        ];
    }
}
