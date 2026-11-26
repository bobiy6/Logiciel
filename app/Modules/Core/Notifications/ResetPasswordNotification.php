<?php

namespace App\Modules\Core\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Lien de (ré)initialisation du mot de passe. Sert aussi d'invitation pour un nouvel utilisateur.
 */
class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token, public readonly bool $invitation = false) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);
        $minutes = config('auth.passwords.users.expire');

        return $this->invitation
            ? (new MailMessage)
                ->subject('Votre accès à '.config('app.name'))
                ->greeting("Bonjour {$notifiable->name},")
                ->line('Un compte a été créé pour vous. Cliquez sur le bouton ci-dessous pour choisir votre mot de passe.')
                ->action('Choisir mon mot de passe', $url)
                ->line("Ce lien expire dans {$minutes} minutes. Vous pourrez en demander un nouveau depuis la page de connexion.")
            : (new MailMessage)
                ->subject('Réinitialisation de votre mot de passe')
                ->greeting("Bonjour {$notifiable->name},")
                ->line('Vous recevez cet e-mail car une réinitialisation du mot de passe a été demandée pour votre compte.')
                ->action('Réinitialiser le mot de passe', $url)
                ->line("Ce lien expire dans {$minutes} minutes.")
                ->line("Si vous n'êtes pas à l'origine de cette demande, ignorez cet e-mail.");
    }
}
