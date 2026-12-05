<?php

namespace App\Modules\Messaging\Support;

use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Messaging\Models\SmsMessage;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Workshop\Models\Ticket;

/** SMS d'un ticket pour sa fiche. */
class TicketMessages
{
    public static function for(User $user, Ticket $ticket): ?array
    {
        if (! app(FeatureManager::class)->enabled('sms') || ! $user->can('messages.view')) {
            return null;
        }
        $ticket->loadMissing('customer');
        $store = Store::findOrFail($ticket->store_id);

        return [
            'items' => SmsMessage::where('ticket_id', $ticket->id)->latest('id')->limit(20)->get()
                ->map(fn (SmsMessage $m) => ['id' => $m->id, 'body' => $m->body, 'status' => $m->status, 'channel' => $m->channel, 'kind' => $m->kind, 'error' => $m->error, 'created_at' => $m->created_at->toDateTimeString()])->all(),
            'canSend' => $user->can('messages.send'),
            'canText' => MessagingService::canText($ticket->customer, $store),
            'to' => MessagingService::normalize($ticket->customer?->mobile ?: $ticket->customer?->phone, $store),
            'consent' => (bool) $ticket->customer?->accepts_sms,
            'vars' => MessagingService::ticketVars($ticket),
        ];
    }
}
