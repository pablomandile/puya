<?php

namespace Database\Factories;

use App\Models\Lugar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lugar>
 */
class LugarFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Centro '.fake()->unique()->city(),
            'tipo' => Lugar::TIPO_CENTRO,
        ];
    }

    public function anexo(): static
    {
        return $this->state(fn () => [
            'nombre' => 'Anexo '.fake()->unique()->city(),
            'tipo' => Lugar::TIPO_ANEXO,
        ]);
    }
}
