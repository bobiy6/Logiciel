<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Workshop\Models\Ticket;

/** Pièces prévues pour un ticket (fiche ticket). */
class TicketParts
{
    public static function for(User $user, Ticket $ticket): ?array
    {
        if (! app(FeatureManager::class)->enabled('stock') || ! $user->can('stock.view')) {
            return null;
        }

        return TicketPart::with(['product:id,name,sku,track_stock', 'purchaseOrderLine.order:id,number,status,expected_at'])
            ->where('ticket_id', $ticket->id)->where('status', '!=', 'released')->orderBy('id')->get()
            ->map(fn (TicketPart $p) => [
                'id' => $p->id, 'status' => $p->status, 'label' => TicketPart::STATUSES[$p->status] ?? $p->status,
                'quantity' => (float) $p->quantity, 'unit_price' => (string) $p->unit_price,
                'product' => $p->product?->only('id', 'name', 'sku'),
                'order' => $p->purchaseOrderLine?->order ? [
                    'id' => $p->purchaseOrderLine->order->id, 'number' => $p->purchaseOrderLine->order->number,
                    'expected_at' => $p->purchaseOrderLine->order->expected_at?->toDateString(),
                ] : null,
                'invoiced' => (bool) $p->invoice_id,
            ])->all();
    }
}
