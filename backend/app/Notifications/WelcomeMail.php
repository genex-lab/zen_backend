<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WelcomeMail extends Notification
{
    public function __construct(private readonly bool $awaitingApproval = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Bienvenue sur ZenPrix !')
            ->greeting('Bienvenue sur ZenPrix !')
            ->line($this->awaitingApproval
                ? 'Votre inscription a bien été enregistrée. Veuillez attendre qu’un administrateur du site approuve votre compte avant d’accéder au panneau d’administration.'
                : 'Votre inscription est confirmée. Votre compte est prêt à être utilisé.')
            ->salutation('L’équipe ZenPrix');
    }
}
