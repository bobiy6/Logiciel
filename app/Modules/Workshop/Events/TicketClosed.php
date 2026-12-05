<?php

namespace App\Modules\Workshop\Events;

use App\Modules\Workshop\Models\Ticket;
use Illuminate\Foundation\Events\Dispatchable;

/** Ticket clôturé : restitué au client (pickedUp) ou abandonné / non réparable. */
class TicketClosed
{
    use Dispatchable;

    public function __construct(public readonly Ticket $ticket, public readonly bool $pickedUp) {}
}
