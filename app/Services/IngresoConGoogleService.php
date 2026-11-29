<?php

namespace App\Services;

use App\Models\User;
use App\Support\CuentaDeGoogle;
use Illuminate\Support\Facades\DB;

/**
 * Resuelve una cuenta de Google en un usuario de Puya.
 *
 * Entrar bien a Google NO alcanza para escuchar: el material tiene derechos de
 * la editorial. Quien entra por primera vez queda pendiente hasta que un admin
 * lo apruebe. Los emails de ADMIN_EMAILS son la excepción: entran aprobados y
 * como admins, que es lo que permite arrancar con la base vacía.
 */
class IngresoConGoogleService
{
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
        return DB::transaction(function () use ($cuenta) {
            // Por google_id primero: el email de una cuenta de Google puede cambiar.
            $usuario = User::query()->where('google_id', $cuenta->id)->first()
                ?? User::query()->where('email', $cuenta->email)->first()
                ?? new User(['estado' => User::ESTADO_PENDIENTE, 'rol' => User::ROL_USUARIO]);

            $usuario->google_id = $cuenta->id;
            $usuario->email = $cuenta->email;

            // La foto de Google caduca y el nombre puede cambiar: se refrescan en
            // cada ingreso, que es la única vez que los tenemos.
            $usuario->name = $cuenta->nombre;
            $usuario->avatar_url = $cuenta->avatar;

            // El email lo verificó Google.
            $usuario->email_verified_at ??= now();

            /*
             * ADMIN_EMAILS manda siempre, también sobre una cuenta que ya existía:
             * es la forma de recuperar el acceso si alguien bloqueó o le sacó el
             * rol al único admin.
             */
            if (in_array($cuenta->email, config('puya.admin_emails'), strict: true)) {
                $usuario->rol = User::ROL_ADMIN;

                if (! $usuario->estaAprobado()) {
                    $usuario->estado = User::ESTADO_APROBADO;
                    $usuario->aprobado_en = now();
                }
            }

            $usuario->save();

            return $usuario;
        });
    }
}
