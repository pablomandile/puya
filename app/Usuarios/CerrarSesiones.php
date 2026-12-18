<?php

namespace App\Usuarios;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Corta todas las sesiones abiertas de una cuenta: las de la base y el «recordarme».
 *
 * Se usa cuando la cuenta cambia de manos, o cuando alguien que pudo haber estado
 * adentro deja de tener la llave: Google prueba que el email es de otra persona y
 * se borra la clave, o se restablece la contraseña desde el mail. Sin esto, quien
 * ya estaba adentro seguiría adentro. Guardar la cuenta queda a cargo de quien llama.
 */
class CerrarSesiones
{
    public function __invoke(User $usuario): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config()->string('session.table', 'sessions'))
                ->where('user_id', $usuario->getKey())
                ->delete();
        }

        $usuario->setRememberToken(Str::random(60));
    }
}
