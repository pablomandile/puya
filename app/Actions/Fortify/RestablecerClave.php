<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Usuarios\CerrarSesiones;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/**
 * La contraseña nueva que llega desde el link del mail. Sirve también para que
 * quien entraba sólo con Google se arme una.
 */
class RestablecerClave implements ResetsUserPasswords
{
    use ReglasDeClave;

    public function __construct(private readonly CerrarSesiones $cerrarSesiones) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->reglasDeClave(),
        ])->validate();

        $user->forceFill(['password' => $input['password']]);

        // Llegó al mail: el email es suyo.
        $user->email_verified_at ??= now();

        // Quien tenía la clave vieja (o una sesión abierta) queda afuera.
        ($this->cerrarSesiones)($user);

        $user->save();
    }
}
