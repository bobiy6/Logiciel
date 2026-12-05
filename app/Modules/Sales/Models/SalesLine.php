<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait SalesLine
{
    public function initializeSalesLine(): void
    {
        // Le coût d'achat d'une ligne sert aux marges internes : jamais sérialisé.
        $this->hidden[] = 'unit_cost';
        $this->mergeCasts([
            'quantity' => 'decimal:3', 'unit_price' => 'decimal:4', 'discount_percent' => 'decimal:2', 'vat_rate' => 'decimal:2',
            'total' => 'decimal:2', 'net_amount' => 'decimal:2', 'vat_amount' => 'decimal:2', 'unit_cost' => 'decimal:4',
        ]);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
