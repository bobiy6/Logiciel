<?php

namespace App\Modules\Messaging\Listeners;

use App\Modules\Core\Models\Store;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Messaging\Models\ReviewRequest;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Messaging\Support\MessagingSettings;
use App\Modules\Workshop\Events\TicketClosed;
use App\Modules\Workshop\Events\TicketStatusChanged;
use Illuminate\Support\Facades\Log;

/**
 * - Changement de statut prévu pour un SMS (ex. « Prêt ») : SMS / WhatsApp au client (s'il l'a accepté).
 * - Appareil restitué : demande d'avis Google programmée (client ayant accepté d'être contacté,
 *   au plus une fois par période réglable, par défaut 180 jours).
 */
class NotifyCustomers
{
    public function __construct(private readonly MessagingService $messaging, private readonly FeatureManager $features) {}

    public function handleStatusChanged(TicketStatusChanged $event): void
    {
        $ticket = $event->ticket->loadMissing(['customer', 'device']);
        $ticket->setRelation('store', Store::find($ticket->store_id));
        if ($event->notify === false || ! $event->status->notify_sms || ! $this->features->enabled('sms') || ! MessagingService::canText($ticket->customer, $ticket->store)) {
            return;
        }
        $template = $event->status->sms_message ?: 'Bonjour {prenom}, votre réparation {numero} ({appareil}) : {statut}. {lien} — {magasin}';
        try {
            $this->messaging->send($ticket->customer, $ticket->store, MessagingService::render($template, MessagingService::ticketVars($ticket)), 'status', ['ticket' => $ticket]);
        } catch (\Throwable $e) {
            Log::warning('SMS de statut non envoyé : '.$e->getMessage());
        }
    }

    public function handleTicketClosed(TicketClosed $event): void
    {
        $ticket = $event->ticket->loadMissing('customer');
        $ticket->setRelation('store', Store::find($ticket->store_id));
        $customer = $ticket->customer;
        if (! $event->pickedUp || ! $this->features->enabled('reviews') || ! $customer?->accepts_marketing || ! MessagingSettings::reviewUrl($ticket->store_id)) {
            return;
        }
        $interval = (int) MessagingSettings::get('review_interval_days');
        if (ReviewRequest::where('customer_id', $customer->id)->where('status', '!=', 'skipped')->where('created_at', '>=', now()->subDays($interval))->exists()) {
            return;
        }
        $channel = $this->features->enabled('sms') && MessagingService::canText($customer, $ticket->store) ? (MessagingSettings::get('channel') ?? 'sms') : ($customer->email && $customer->accepts_email ? 'email' : null);
        if (! $channel) {
            return;
        }
        ReviewRequest::create([
            'store_id' => $ticket->store_id, 'customer_id' => $customer->id, 'ticket_id' => $ticket->id, 'channel' => $channel,
            'status' => 'pending', 'send_at' => now()->addHours((int) MessagingSettings::get('review_delay_hours')),
        ]);
    }

    public function subscribe(): array
    {
        return [
            TicketStatusChanged::class => 'handleStatusChanged',
            TicketClosed::class => 'handleTicketClosed',
        ];
    }
}
