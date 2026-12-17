<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Por defecto, un usuario común ya aprobado: es el caso de casi todos los tests.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'google_id' => (string) fake()->unique()->numerify('1###############'),
            'avatar_url' => null,
            'rol' => User::ROL_USUARIO,
            'estado' => User::ESTADO_APROBADO,
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => ['rol' => User::ROL_ADMIN]);
    }

    public function editor(): static
    {
        return $this->state(fn () => ['rol' => User::ROL_EDITOR]);
    }

    public function pendiente(): static
    {
        return $this->state(fn () => ['estado' => User::ESTADO_PENDIENTE]);
    }

    public function bloqueado(): static
    {
        return $this->state(fn () => ['estado' => User::ESTADO_BLOQUEADO]);
    }
}
