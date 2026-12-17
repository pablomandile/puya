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
     * Por defecto, un coordinador ya aprobado y con el email confirmado: es el caso de casi todos los tests.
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
            'rol' => User::ROL_COORDINADOR,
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

    /** Se registró con email y contraseña: sin Google. */
    public function conClave(string $clave = 'una-clave-larga'): static
    {
        return $this->state(fn () => ['password' => $clave, 'google_id' => null]);
    }

    public function sinConfirmar(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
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
