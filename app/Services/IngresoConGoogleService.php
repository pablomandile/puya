<?php

namespace App\Services;

use App\Models\User;
use App\Support\CuentaDeGoogle;
use App\Usuarios\AvisarCuentaEnEspera;
use Illuminate\Support\Facades\DB;

/**
 * Resuelve una cuenta de Google en un usuario de Puya.
 *
 * Entrar bien a Google NO alcanza para escuchar: el material tiene derechos de
 * la editorial. Quien entra por primera vez queda pendiente hasta que un admin
 * lo apruebe. Los emails de ADMIN_EMAILS son la excepción: entran aprobados y
 * como admins, que es lo que permite arrancar con la base vacía (ver
 * User::aplicarAdminEmails).
 */
class IngresoConGoogleService
{
    public function __construct(private readonly AvisarCuentaEnEspera $avisar) {}

    /**
     * Sin credenciales, las rutas de /auth/google contestan 404 en vez de
     * explotar con un error de Socialite: el código puede estar desplegado antes
     * de que exista el cliente en Google Cloud.
     */
    public static function configurado(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'));
    }

    public function resolver(CuentaDeGoogle $cuenta): User
    {
        // Si Google es quien confirma el email (una cuenta nueva, o una con clave
        // sin confirmar), la cuenta recién ahora se puede aprobar.
        $recienConfirmada = false;

        $usuario = DB::transaction(function () use ($cuenta, &$recienConfirmada) {
            // Por google_id primero: el email de una cuenta de Google puede cambiar.
            $usuario = User::query()->where('google_id', $cuenta->id)->first()
                ?? User::query()->where('email', $cuenta->email)->first()
                ?? new User(['estado' => User::ESTADO_PENDIENTE, 'rol' => User::ROL_COORDINADOR]);

            /*
             * Una cuenta registrada con contraseña y el email SIN confirmar puede
             * ser de un impostor que usó el email de esta persona. Google acaba de
             * probar quién es la dueña del email: la contraseña se borra, así
             * nadie más entra a la cuenta que ahora queda unida a Google.
             */
            if ($usuario->exists && $usuario->email_verified_at === null) {
                $usuario->password = null;
            }

            $usuario->google_id = $cuenta->id;
            $usuario->email = $cuenta->email;

            // La foto de Google caduca y el nombre puede cambiar: se refrescan en
            // cada ingreso, que es la única vez que los tenemos.
            $usuario->name = $cuenta->nombre;
            $usuario->avatar_url = $cuenta->avatar;

            // El email lo verificó Google.
            $recienConfirmada = $usuario->email_verified_at === null;
            $usuario->email_verified_at ??= now();

            $usuario->aplicarAdminEmails();

            $usuario->save();

            return $usuario;
        });

        // Fuera de la transacción: el mail sale con la cuenta ya guardada.
        if ($recienConfirmada) {
            ($this->avisar)($usuario);
        }

        return $usuario;
    }
}
