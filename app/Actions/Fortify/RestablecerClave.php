<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Usuarios\CerrarSesiones;
use Illuminate\Auth\Events\Verified;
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
        $recienConfirmado = $user->email_verified_at === null;
        $user->email_verified_at ??= now();

        // Quien tenía la clave vieja (o una sesión abierta) queda afuera.
        ($this->cerrarSesiones)($user);

        $user->save();

        /*
         * Como confirmar el email por el link: aplica ADMIN_EMAILS y, si queda
         * pendiente, les avisa a los admins (el listener está en AppServiceProvider).
         */
        if ($recienConfirmado) {
            event(new Verified($user));
        }
    }
}
