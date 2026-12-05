<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Ticket extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore, SoftDeletes;

    public const PRIORITIES = ['low' => 'Basse', 'normal' => 'Normale', 'high' => 'Haute', 'urgent' => 'Urgente'];

    public const UNLOCK_TYPES = ['none' => 'Aucun', 'pin' => 'Code PIN', 'password' => 'Mot de passe', 'pattern' => 'Schéma'];

    protected $fillable = [
        'customer_id', 'device_id', 'status_id', 'assigned_to', 'priority', 'problem', 'diagnosis', 'accessories',
        'checklist', 'unlock_type', 'unlock_code', 'estimated_price', 'deposit_amount', 'due_at',
    ];

    /** Le code de déverrouillage n'est jamais sérialisé ni copié dans le journal d'audit. */
    protected $hidden = ['unlock_code', 'public_token', 'intake_signature_path', 'pickup_signature_path'];

    protected $attributes = ['priority' => 'normal'];

    protected function casts(): array
    {
        return [
            'checklist' => 'array',
            'unlock_code' => 'encrypted',
            'estimated_price' => 'decimal:2',
            'deposit_amount' => 'decimal:2',
            'due_at' => 'date',
            'warranty_until' => 'date',
            'intake_signed_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'ready_at' => 'datetime',
            'closed_at' => 'datetime',
            'last_reminder_at' => 'datetime',
            'is_warranty' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Ticket $ticket) {
            $ticket->public_token ??= Str::random(48);
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class)->withTrashed();
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(TicketStatus::class, 'status_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function warrantyParent(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'warranty_parent_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(TicketNote::class);
    }

    public function statusChanges(): HasMany
    {
        return $this->hasMany(TicketStatusChange::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(TimeEntry::class);
    }

    public function hasUnlockCode(): bool
    {
        return ! empty($this->getRawOriginal('unlock_code'));
    }

    public function isOverdue(): bool
    {
        return $this->due_at && ! $this->closed_at && $this->due_at->endOfDay()->isPast();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('closed_at');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($term)).'%';

        return $query->where(function (Builder $q) use ($term, $like) {
            $q->whereRaw('lower(tickets.number) like ?', [$like])
                ->orWhereRaw('lower(tickets.problem) like ?', [$like])
                ->orWhereHas('customer', fn (Builder $c) => $c->search($term))
                ->orWhereHas('device', fn (Builder $d) => $d->identifier($term)
                    ->orWhereRaw("lower(coalesce(brand,'') || ' ' || coalesce(model,'')) like ?", [$like]));
        });
    }

    public function auditLabel(): string
    {
        return $this->number;
    }
}
