<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrder extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore, SoftDeletes;

    public const STATUSES = [
        'draft' => 'Brouillon',
        'ordered' => 'Commandée',
        'partial' => 'Reçue en partie',
        'received' => 'Reçue',
        'cancelled' => 'Annulée',
    ];

    protected $fillable = ['supplier_id', 'expected_at', 'supplier_reference', 'notes'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['expected_at' => 'date', 'ordered_at' => 'datetime', 'received_at' => 'datetime', 'total_net' => 'decimal:2'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('position');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class)->latest('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['ordered', 'partial'], true);
    }

    public function isLate(): bool
    {
        return $this->isOpen() && $this->expected_at && $this->expected_at->endOfDay()->isPast();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', ['ordered', 'partial']);
    }

    public function auditLabel(): string
    {
        return $this->number;
    }
}
