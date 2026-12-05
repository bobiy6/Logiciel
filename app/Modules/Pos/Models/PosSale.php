<?php

namespace App\Modules\Pos\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ticket de caisse (vente ou remboursement) : figé dès son enregistrement, chaîné par hash. */
class PosSale extends Model
{
    use BelongsToOrganization, BelongsToStore;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime', 'total_net' => 'decimal:2', 'total_vat' => 'decimal:2', 'total_gross' => 'decimal:2',
            'vat_breakdown' => 'array', 'payments' => 'array', 'seller' => 'array', 'buyer' => 'array',
            'cash_given' => 'decimal:2', 'change_given' => 'decimal:2', 'print_count' => 'integer',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PosSaleLine::class)->orderBy('position');
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(RegisterSession::class, 'register_session_id');
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function refundedSale(): BelongsTo
    {
        return $this->belongsTo(self::class, 'refunded_sale_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'refunded_sale_id');
    }

    public function isRefund(): bool
    {
        return $this->type === 'refund';
    }

    public function label(): string
    {
        return ($this->isRefund() ? 'Remboursement ' : 'Ticket ').$this->number;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereRaw('number ILIKE ?', ['%'.$term.'%'])->orWhereHas('customer', fn ($c) => $c->search($term)));
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
