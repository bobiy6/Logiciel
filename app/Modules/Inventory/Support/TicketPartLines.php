<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Services\FeatureManager;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Sales\Contracts\TicketLinesProvider;
use App\Modules\Workshop\Models\Ticket;

/** Pièces prévues pour un ticket, à reprendre sur sa facture. */
class TicketPartLines implements TicketLinesProvider
{
    public function linesFor(Ticket $ticket): array
    {
        if (! app(FeatureManager::class)->enabled('stock')) {
            return [];
        }

        return TicketPart::with('product')->where('ticket_id', $ticket->id)->whereNull('invoice_id')
            ->whereIn('status', ['awaiting', 'ordered', 'reserved', 'consumed'])->orderBy('id')->get()
            ->map(fn (TicketPart $p) => [
                'product_id' => $p->product_id,
                'product_type' => $p->product->type,
                'description' => $p->product->name,
                'quantity' => (string) $p->quantity,
                'unit_price_gross' => (string) $p->unit_price,
                'vat_code' => $p->product->vat_code,
            ])->all();
    }
}
