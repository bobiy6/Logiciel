<?php

namespace App\Modules\Loyalty\Models;

use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Mouvement de points d'un client : ajout seul (trigger PostgreSQL). */
class PointTransaction extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    public const TYPES = [
        'purchase' => 'Achat de points',
        'use' => 'Paiement en points',
        'refund' => 'Paiement en points annulé',
        'cancel' => 'Achat de points annulé',
        'adjustment' => 'Ajustement manuel',
        'expiration' => 'Expiration',
    ];

    protected $fillable = ['store_id', 'customer_id', 'type', 'points', 'balance_after', 'reason', 'source_type', 'source_id', 'user_id'];

    protected function casts(): array
    {
        return ['points' => 'decimal:2', 'balance_after' => 'decimal:2', 'created_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
