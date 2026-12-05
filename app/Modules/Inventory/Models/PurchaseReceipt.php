<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseReceipt extends Model
{
    use BelongsToOrganization, BelongsToStore;

    protected $fillable = ['store_id', 'purchase_order_id', 'delivery_note', 'lines', 'user_id'];

    protected function casts(): array
    {
        return ['lines' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
