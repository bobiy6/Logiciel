<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Models\User;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relations communes aux devis et aux factures.
 */
trait SalesDocumentRelations
{
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function isBusinessCustomer(): bool
    {
        return $this->customer?->type === 'company';
    }
}
