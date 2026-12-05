<?php

namespace App\Modules\Contracts\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Contrat de maintenance ou d'assistance : période, prix, heures incluses, reconduction. */
class Contract extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore, SoftDeletes;

    public const TYPES = ['maintenance' => 'Maintenance', 'support' => 'Assistance', 'other' => 'Autre'];

    public const STATUSES = ['active' => 'Actif', 'expired' => 'Expiré', 'renewed' => 'Renouvelé', 'cancelled' => 'Résilié'];

    protected $fillable = [
        'customer_id', 'type', 'title', 'description', 'internal_notes', 'starts_on', 'ends_on', 'duration_months',
        'price', 'vat_code', 'auto_renew', 'notice_days', 'included_minutes',
    ];

    protected $hidden = ['public_token', 'internal_notes'];

    protected $attributes = ['type' => 'maintenance', 'status' => 'active', 'vat_code' => 'standard', 'duration_months' => 12, 'notice_days' => 30];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date', 'ends_on' => 'date', 'price' => 'decimal:2', 'auto_renew' => 'boolean',
            'included_minutes' => 'integer', 'used_minutes' => 'integer', 'duration_months' => 'integer', 'notice_days' => 'integer',
            'expiry_alert_sent_at' => 'datetime', 'cancelled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function usages(): HasMany
    {
        return $this->hasMany(ContractUsage::class)->latest('used_on')->latest('id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function remainingMinutes(): ?int
    {
        return $this->included_minutes === null ? null : $this->included_minutes - $this->used_minutes;
    }

    public function daysLeft(): int
    {
        return (int) now()->startOfDay()->diffInDays($this->ends_on->copy()->startOfDay(), false);
    }

    public function isExpiringSoon(): bool
    {
        return $this->isActive() && $this->daysLeft() <= $this->notice_days;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('number ILIKE ?', [$like])->orWhereRaw('title ILIKE ?', [$like])
            ->orWhereHas('customer', fn ($c) => $c->search($term)));
    }

    public function auditLabel(): string
    {
        return "Contrat {$this->number}";
    }
}
