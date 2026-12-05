<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Quote extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore, SalesDocumentRelations, SoftDeletes;

    public const STATUSES = [
        'draft' => 'Brouillon', 'sent' => 'Envoyé', 'accepted' => 'Accepté', 'refused' => 'Refusé',
        'expired' => 'Expiré', 'invoiced' => 'Facturé',
    ];

    /** Statuts dans lesquels le devis peut encore être modifié. */
    public const EDITABLE = ['draft', 'sent'];

    protected $fillable = ['customer_id', 'ticket_id', 'price_mode', 'vat_regime', 'issue_date', 'valid_until', 'title', 'notes', 'internal_notes'];

    protected $hidden = ['public_token', 'signature_path', 'internal_notes', 'accepted_ip'];

    protected $attributes = ['status' => 'draft', 'price_mode' => 'gross', 'vat_regime' => 'normal', 'vat_breakdown' => '[]'];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date', 'valid_until' => 'date', 'vat_breakdown' => 'array',
            'total_net' => 'decimal:2', 'total_vat' => 'decimal:2', 'total_gross' => 'decimal:2',
            'sent_at' => 'datetime', 'reminded_at' => 'datetime', 'accepted_at' => 'datetime', 'refused_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Quote $quote) {
            $quote->public_token ??= Str::random(48);
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->orderBy('position')->orderBy('id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    public function canBeAnswered(): bool
    {
        return $this->status === 'sent' && (! $this->valid_until || ! $this->valid_until->endOfDay()->isPast());
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('quotes.number ILIKE ?', [$like])
            ->orWhereRaw('quotes.title ILIKE ?', [$like])
            ->orWhereHas('customer', fn (Builder $c) => $c->search($term)));
    }

    public function auditLabel(): string
    {
        return "Devis {$this->number}";
    }
}
