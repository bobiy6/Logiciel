<?php

namespace App\Modules\Contracts\Listeners;

use App\Modules\Contracts\Models\Contract;
use App\Modules\Contracts\Models\ContractUsage;
use App\Modules\Contracts\Services\ContractService;
use App\Modules\Workshop\Events\TicketClosed;

/** Ticket clôturé rattaché à un contrat : le temps passé (chronomètre) est imputé au contrat. */
class SyncContractUsage
{
    public function __construct(private readonly ContractService $contracts) {}

    public function handleTicketClosed(TicketClosed $event): void
    {
        $ticket = $event->ticket;
        if (! $ticket->contract_id || ContractUsage::where('ticket_id', $ticket->id)->exists()) {
            return;
        }
        $contract = Contract::find($ticket->contract_id);
        $minutes = (int) $ticket->timeEntries()->sum('minutes');
        if (! $contract || $minutes <= 0) {
            return;
        }
        $this->contracts->addUsage($contract, $minutes, "Ticket {$ticket->number}".($ticket->problem ? ' — '.str($ticket->problem)->limit(120) : ''), null, $ticket);
    }

    public function subscribe(): array
    {
        return [TicketClosed::class => 'handleTicketClosed'];
    }
}
