<?php

namespace App\Usuarios;

use App\Models\User;
use App\Notifications\CuentaEnEspera;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Les avisa por mail a los admins que una cuenta espera aprobación.
 *
 * Se llama cuando la cuenta ya se puede aprobar: pendiente y con el email
 * confirmado (al entrar con Google, o al abrir el link del mail). Así no llegan
 * avisos de registros que nunca se confirman.
 *
 * Van a los admins aprobados y a ADMIN_EMAILS (que pueden no tener cuenta
 * todavía), sin repetir, cada uno en su propio mail.
 */
class AvisarCuentaEnEspera
{
    public function __invoke(User $usuario): void
    {
        if ($usuario->estado !== User::ESTADO_PENDIENTE || $usuario->email_verified_at === null) {
            return;
        }

        $destinos = User::query()
            ->where('rol', User::ROL_ADMIN)
            ->where('estado', User::ESTADO_APROBADO)
            ->pluck('email')
            ->map(fn (string $email) => mb_strtolower($email))
            ->merge(config()->array('puya.admin_emails'))
            ->unique()
            ->values();

        foreach ($destinos as $email) {
            /*
             * La cola es sync: el mail sale en el mismo pedido. Si el SMTP falla,
             * que quede en el log y no le explote la pantalla a quien se registra.
             */
            try {
                Notification::route('mail', $email)->notify(new CuentaEnEspera($usuario));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }
}
