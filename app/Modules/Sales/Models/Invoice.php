<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Facture ou note de crédit. Brouillon modifiable ; une fois émise, figée (triggers PostgreSQL).
 */
class Invoice extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore, SalesDocumentRelations;

    public const TYPES = ['invoice' => 'Facture', 'credit_note' => 'Note de crédit'];

    public const PAYMENT_STATUSES = ['unpaid' => 'Non payée', 'partial' => 'Partiellement payée', 'paid' => 'Payée'];

    protected $fillable = [
        'type', 'customer_id', 'ticket_id', 'quote_id', 'credited_invoice_id', 'is_deposit', 'price_mode', 'vat_regime',
        'supply_date', 'due_date', 'title', 'notes', 'internal_notes',
    ];

    protected $hidden = ['public_token', 'internal_notes', 'pdf_path', 'hash', 'previous_hash'];

    protected $attributes = [
        'type' => 'invoice', 'status' => 'draft', 'price_mode' => 'gross', 'vat_regime' => 'normal', 'vat_breakdown' => '[]',
        'payment_status' => 'unpaid', 'amount_paid' => 0, 'amount_credited' => 0,
    ];

    protected function casts(): array
    {
        return [
            'issue_date' => 'date', 'supply_date' => 'date', 'due_date' => 'date', 'vat_breakdown' => 'array',
            'seller' => 'array', 'buyer' => 'array', 'mentions' => 'array', 'is_deposit' => 'boolean',
            'total_net' => 'decimal:2', 'total_vat' => 'decimal:2', 'total_gross' => 'decimal:2',
            'amount_paid' => 'decimal:2', 'amount_credited' => 'decimal:2',
            'issued_at' => 'datetime', 'paid_at' => 'datetime', 'last_reminder_at' => 'datetime', 'sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Invoice $invoice) {
            $invoice->public_token ??= Str::random(48);
        });
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position')->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_on')->orderBy('id');
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class)->withTrashed();
    }

    public function creditedInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'credited_invoice_id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(Invoice::class, 'credited_invoice_id')->where('type', 'credit_note');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by')->withTrashed();
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isCreditNote(): bool
    {
        return $this->type === 'credit_note';
    }

    /** Montant restant dû (facture) ou restant à rembourser (note de crédit). */
    public function balance(): string
    {
        $balance = (float) $this->total_gross - (float) $this->amount_paid - (float) $this->amount_credited;

        return number_format(max(0, $balance), 2, '.', '');
    }

    public function isOverdue(): bool
    {
        return $this->status === 'issued' && $this->type === 'invoice' && $this->payment_status !== 'paid'
            && (float) $this->balance() > 0 && $this->due_date && $this->due_date->endOfDay()->isPast();
    }

    public function scopeIssued(Builder $query): Builder
    {
        return $query->where('status', 'issued');
    }

    public function scopeInvoices(Builder $query): Builder
    {
        return $query->where('type', 'invoice');
    }

    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->issued()->invoices()->where('payment_status', '!=', 'paid')
            ->whereRaw('total_gross - amount_paid - amount_credited > 0');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('invoices.number ILIKE ?', [$like])
            ->orWhereRaw('invoices.title ILIKE ?', [$like])
            ->orWhereHas('customer', fn (Builder $c) => $c->search($term)));
    }

    public function label(): string
    {
        if ($this->isDraft()) {
            return ($this->isCreditNote() ? 'Note de crédit' : 'Facture').' (brouillon)';
        }

        return ($this->isCreditNote() ? 'Note de crédit ' : 'Facture ').$this->number;
    }

    public function auditLabel(): string
    {
        return $this->label();
    }

    protected function auditPrefix(): string
    {
        return $this->type === 'credit_note' ? 'credit_notes' : 'invoices';
    }
}
