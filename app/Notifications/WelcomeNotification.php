<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo de bienvenida al registrarse. Sólo email (no hay bandeja in-app
 * para un usuario recién creado) y **no** va en cola: como
 * TaskSharedNotification, se envía en la misma request para no depender
 * de un worker. Un fallo de envío no debe romper el registro (el
 * controlador lo captura).
 */
class WelcomeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public ?string $roleName = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Bienvenido a GrowthOS')
            ->greeting("Hola {$notifiable->name},")
            ->line('Tu cuenta ya está lista: entra con este correo y la contraseña que elegiste al registrarte.')
            ->when(
                $this->roleName,
                fn (MailMessage $mail) => $mail->line("Rol asignado: {$this->roleName}.")
            )
            ->action('Iniciar sesión', route('login'))
            ->line('Si no fuiste tú quien creó esta cuenta, ignora este correo.');
    }
}
