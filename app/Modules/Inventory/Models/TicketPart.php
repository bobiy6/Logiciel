<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use App\Modules\Sales\Models\Product;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce prévue pour une réparation.
 * awaiting (à commander) → ordered (en commande) → reserved (réservée en stock) → consumed (utilisée) ; released = annulée.
 */
class TicketPart extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore;

    public const STATUSES = [
        'awaiting' => 'À commander',
        'ordered' => 'En commande',
        'reserved' => 'Réservée',
        'consumed' => 'Utilisée',
        'released' => 'Annulée',
    ];

    public const OPEN = ['awaiting', 'ordered', 'reserved'];

    protected $fillable = ['store_id', 'ticket_id', 'product_id', 'quantity', 'unit_price', 'status', 'purchase_order_line_id', 'invoice_id', 'consumed_at', 'created_by'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_price' => 'decimal:2', 'consumed_at' => 'datetime'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function purchaseOrderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class);
    }

    protected function auditPrefix(): string
    {
        return 'ticket_parts';
    }

    public function auditLabel(): string
    {
        return ($this->product?->name ?? 'Pièce').' — '.($this->ticket?->number ?? '');
    }
}
