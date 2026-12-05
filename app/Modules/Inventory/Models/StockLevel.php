<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use App\Modules\Sales\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stock d'un article dans un magasin (mis à jour uniquement par StockService). */
class StockLevel extends Model
{
    use BelongsToOrganization, BelongsToStore;

    protected $fillable = ['store_id', 'product_id', 'min_quantity', 'reorder_quantity', 'location'];

    protected $attributes = ['quantity' => 0, 'reserved' => 0];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'reserved' => 'decimal:3', 'min_quantity' => 'decimal:3', 'reorder_quantity' => 'decimal:3'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function available(): float
    {
        return (float) $this->quantity - (float) $this->reserved;
    }

    public function isLow(): bool
    {
        return $this->min_quantity !== null && $this->available() <= (float) $this->min_quantity;
    }
}
