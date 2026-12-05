<?php

namespace App\Modules\Pos\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Sales\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PosSaleLine extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['*'];

    protected $hidden = ['unit_cost'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_price' => 'decimal:4', 'discount_percent' => 'decimal:2', 'vat_rate' => 'decimal:2',
            'total' => 'decimal:2', 'net_amount' => 'decimal:2', 'vat_amount' => 'decimal:2', 'unit_cost' => 'decimal:4'];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(PosSale::class, 'pos_sale_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
