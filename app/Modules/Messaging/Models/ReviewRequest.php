<?php

namespace App\Modules\Messaging\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Demande d'avis Google programmée après un retrait. */
class ReviewRequest extends Model
{
    use BelongsToOrganization, BelongsToStore;

    protected $fillable = ['store_id', 'customer_id', 'ticket_id', 'channel', 'status', 'send_at', 'sent_at'];

    protected function casts(): array
    {
        return ['send_at' => 'datetime', 'sent_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }
}
