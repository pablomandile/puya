<?php

namespace Database\Factories;

use App\Models\Lugar;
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
            'estado' => User::ESTADO_APROBADO,
            'remember_token' => Str::random(10),
        ];
    }

    /** Superadmin: ve y maneja todo, sin importar el lugar. */
    public function admin(): static
    {
        return $this->state(fn () => ['superadmin' => true]);
    }

    /** Editor en el Centro de prueba (el mismo de enLugar() en tests/Pest.php). */
    public function editor(): static
    {
        return $this->conRol(User::ROL_EDITOR);
    }

    /** Admin del Centro de prueba, no superadmin. */
    public function adminDeCentro(): static
    {
        return $this->conRol(User::ROL_ADMIN);
    }

    /** Con ese rol en un lugar (por defecto, el Centro de prueba). */
    public function conRol(string $rol, ?Lugar $lugar = null): static
    {
        return $this->afterCreating(function (User $usuario) use ($rol, $lugar) {
            $lugar ??= Lugar::query()->firstOrCreate(
                ['nombre' => 'Lugar de prueba'],
                ['tipo' => Lugar::TIPO_CENTRO],
            );

            $usuario->lugares()->syncWithoutDetaching([$lugar->id => ['rol' => $rol]]);
        });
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
