<?php

namespace App\Modules\Sales\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * E-mail au client avec un devis ou une facture en pièce jointe. Ne transporte que des
 * données copiées (jamais un modèle) : un job en file d'attente n'a pas de contexte d'organisation.
 */
class CustomerDocumentMessage extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array{subject: string, greeting: string, lines: list<string>, action_label: ?string, action_url: ?string, attachment_path: ?string, attachment_name: ?string, store_name: string, store_phone: ?string, store_email: ?string}  $data
     */
    public function __construct(public readonly array $data) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $d = $this->data;
        $mail = (new MailMessage)->subject($d['subject'])->greeting($d['greeting']);

        foreach ($d['lines'] as $line) {
            $mail->line($line);
        }
        if ($d['action_url']) {
            $mail->action($d['action_label'] ?? 'Voir le document', $d['action_url']);
        }
        if ($d['attachment_path'] && Storage::disk('local')->exists($d['attachment_path'])) {
            $mail->attachData(Storage::disk('local')->get($d['attachment_path']), $d['attachment_name'] ?? 'document.pdf', ['mime' => 'application/pdf']);
        }
        if ($d['store_email']) {
            $mail->replyTo($d['store_email'], $d['store_name']);
        }

        $contact = array_filter([$d['store_phone'], $d['store_email']]);

        return $mail->salutation("L'équipe {$d['store_name']}".($contact ? "\n".implode(' · ', $contact) : ''));
    }
}
