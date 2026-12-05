<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore, SoftDeletes;

    protected $fillable = ['invoice_id', 'customer_id', 'store_id', 'amount', 'method', 'paid_on', 'reference', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function auditLabel(): string
    {
        return "Paiement de {$this->amount} €";
    }
}
