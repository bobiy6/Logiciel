<?php

namespace App\Modules\Workshop\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * E-mail au client à propos d'une réparation. Ne transporte que des données copiées
 * (jamais un modèle) : un job en file d'attente n'a pas de contexte d'organisation.
 */
class CustomerTicketMessage extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{subject: string, greeting: string, lines: list<string>, ticket_number: string, device: string, status: string, portal_url: ?string, store_name: string, store_phone: ?string, store_email: ?string}  $data
     */
    public function __construct(public readonly array $data) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->data;
        $mail = (new MailMessage)
            ->subject($d['subject'])
            ->greeting($d['greeting']);

        foreach ($d['lines'] as $line) {
            $mail->line($line);
        }

        $mail->line("Réparation n° {$d['ticket_number']} — {$d['device']}")
            ->line("Statut : {$d['status']}");

        if ($d['portal_url']) {
            $mail->action('Suivre ma réparation', $d['portal_url']);
        }

        $contact = array_filter([$d['store_phone'], $d['store_email']]);

        return $mail->salutation("L'équipe {$d['store_name']}".($contact ? "\n".implode(' · ', $contact) : ''));
    }
}
