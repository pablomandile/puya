<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A los admins: una cuenta nueva espera que la aprueben. Lleva quién es, por
 * dónde entró y a qué lugares dice que va, y el link a Usuarios.
 */
class CuentaEnEspera extends Notification
{
    public function __construct(public readonly User $usuario) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $nombre = $this->literal($this->usuario->name);
        $email = $this->literal($this->usuario->email);
        $lugares = $this->usuario->lugares()->orderBy('nombre')->pluck('nombre')->map($this->literal(...));

        return (new MailMessage)
            ->subject("Puya: {$this->usuario->name} espera tu aprobación")
            ->greeting('¡Hola!')
            ->line("**{$nombre}** ({$email}) creó una cuenta en Puya y espera que la apruebes.")
            ->line('Entró '.($this->usuario->google_id ? 'con Google' : 'con email y contraseña, y ya confirmó su email').'.')
            ->line($lugares->isEmpty()
                ? 'Todavía no eligió a qué lugares va.'
                : 'Dice que va a: '.$lugares->join(', ', ' y ').'.')
            ->action('Revisar la cuenta', route('admin.usuarios', ['estado' => User::ESTADO_PENDIENTE]))
            ->line('Hasta que la apruebes no puede escuchar nada.')
            ->salutation('Puya');
    }

    /**
     * El nombre lo escribe quien se registra y las líneas del mail pasan por
     * Markdown: sin esto, un nombre como «[Aprobar](https://...)» sería un link
     * en el mail del admin.
     */
    private function literal(string $texto): string
    {
        return addcslashes($texto, '\\`*_{}[]()#+!|~');
    }
}
