<?php

namespace App\Usuarios;

use App\Models\Lugar;
use App\Models\User;
use App\Notifications\CuentaEnEspera;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Les avisa por mail a quienes pueden aprobarla que una cuenta espera
 * aprobación: los superadmins y los admins de los Centros que pidió.
 *
 * Se llama cuando la cuenta ya se puede aprobar: pendiente y con el email
 * confirmado (al entrar con Google, o al abrir el link del mail). Así no llegan
 * avisos de registros que nunca se confirman.
 *
 * Van a los superadmins aprobados, a ADMIN_EMAILS (que pueden no tener
 * cuenta todavía) y a los admins de sus Centros, sin repetir, cada uno en su
 * propio mail.
 *
 * Con $soloLugares (la persona sumó lugares mientras espera) el aviso va sólo
 * a los admins de esos Centros: los superadmins ya lo recibieron.
 */
class AvisarCuentaEnEspera
{
    /** @param  list<int>|null  $soloLugares */
    public function __invoke(User $usuario, ?array $soloLugares = null): void
    {
        if ($usuario->estado !== User::ESTADO_PENDIENTE || $usuario->email_verified_at === null) {
            return;
        }

        $lugares = $soloLugares ?? $usuario->idsDeLugares();

        $adminsDeSusCentros = User::query()
            ->where('estado', User::ESTADO_APROBADO)
            ->whereHas('lugares', fn (Builder $l) => $l
                ->whereIn('lugares.id', $lugares)
                ->where('lugares.tipo', Lugar::TIPO_CENTRO)
                ->where('lugar_user.rol', User::ROL_ADMIN))
            ->pluck('email');

        $superadmins = $soloLugares !== null ? collect() : User::query()
            ->superadmins()
            ->pluck('email')
            ->merge(config()->array('puya.admin_emails'));

        $destinos = $superadmins
            ->merge($adminsDeSusCentros)
            ->map(fn (string $email) => mb_strtolower($email))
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
