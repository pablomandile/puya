<?php

namespace App\Actions\Fortify;

use App\Models\Lugar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * El registro con email y contraseña. Queda pendiente, como coordinador y con
 * los lugares que eligió: un admin confirma todo eso al aprobarlo. Nunca entra
 * como admin desde acá, ni con un email de ADMIN_EMAILS: eso recién pasa al
 * confirmar el email (ver User::aplicarAdminEmails).
 */
class CrearUsuario implements CreatesNewUsers
{
    use ReglasDeClave;

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        $hayLugares = Lugar::query()->exists();

        $datos = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->reglasDeClave(),
            'lugares' => [$hayLugares ? 'required' : 'nullable', 'array'],
            'lugares.*' => ['integer', Rule::exists(Lugar::class, 'id')],
        ], [
            'lugares.required' => 'Elegí al menos un lugar.',
        ], [
            'name' => 'nombre',
        ])->validate();

        return DB::transaction(function () use ($datos) {
            $usuario = User::create([
                'name' => trim($datos['name']),
                'email' => mb_strtolower($datos['email']),
                'password' => $datos['password'],
                'rol' => User::ROL_COORDINADOR,
                'estado' => User::ESTADO_PENDIENTE,
            ]);

            $usuario->lugares()->sync($datos['lugares'] ?? []);

            return $usuario;
        });
    }
}
