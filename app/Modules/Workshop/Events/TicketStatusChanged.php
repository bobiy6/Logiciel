<?php

namespace App\Modules\Workshop\Events;

use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketStatus;
use Illuminate\Foundation\Events\Dispatchable;

/** Changement de statut d'un ticket ($notify : choix explicite de l'utilisateur, null = réglage du statut). */
class TicketStatusChanged
{
    use Dispatchable;

    public function __construct(public readonly Ticket $ticket, public readonly TicketStatus $status, public readonly ?bool $notify = null) {}
}
