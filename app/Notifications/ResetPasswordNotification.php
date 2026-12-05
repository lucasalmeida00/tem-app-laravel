<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail de redefinição de senha com a identidade visual da plataforma.
 * O remetente vem de config('mail.from') (MAIL_FROM_ADDRESS / MAIL_FROM_NAME).
 */
class ResetPasswordNotification extends Notification
{
    public function __construct(public string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * O link sai sempre de config('app.url') (APP_URL), nunca do host da requisição:
     * os cabeçalhos Host / X-Forwarded-Host são controlados por quem faz o pedido
     * e não podem decidir para onde o e-mail aponta.
     */
    public function resetUrl(object $notifiable): string
    {
        $path = route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false);

        return rtrim((string) config('app.url'), '/') . $path;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $data = [
            'name' => $notifiable->name,
            'resetUrl' => $this->resetUrl($notifiable),
            'logoUrl' => rtrim((string) config('app.url'), '/') . '/assets/img/tem-logo.png',
            'expireMinutes' => (int) config('auth.passwords.' . config('auth.defaults.passwords') . '.expire'),
        ];

        return (new MailMessage)
            ->subject('Redefinição de senha - TEM')
            ->view(['emails.password-reset', 'emails.password-reset-text'], $data);
    }
}
