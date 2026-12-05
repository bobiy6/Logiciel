<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Sales\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderLine extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['purchase_order_id', 'position', 'product_id', 'description', 'supplier_sku', 'quantity', 'quantity_received', 'unit_cost'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'quantity_received' => 'decimal:3', 'unit_cost' => 'decimal:4'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function ticketParts(): HasMany
    {
        return $this->hasMany(TicketPart::class);
    }

    public function remaining(): float
    {
        return max(0, (float) $this->quantity - (float) $this->quantity_received);
    }
}
