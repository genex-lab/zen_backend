<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RegistrationCodeMail extends Notification
{
    public function __construct(public readonly string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Votre code de confirmation ZenPrix')
            ->greeting('Confirmez votre adresse e-mail')
            ->line("Votre code de confirmation est **{$this->code}**.")
            ->line('Ce code est valable 10 minutes. Si vous n’avez pas demandé ce code, ignorez cet e-mail.')
            ->salutation('L’équipe ZenPrix');
    }
}
