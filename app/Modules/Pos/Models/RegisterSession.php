<?php

namespace App\Modules\Pos\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Session de caisse : de l'ouverture (fond de caisse) à la clôture (rapport Z figé). */
class RegisterSession extends Model
{
    use BelongsToOrganization, BelongsToStore;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime', 'closed_at' => 'datetime', 'opening_float' => 'decimal:2', 'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2', 'cash_difference' => 'decimal:2', 'total_gross' => 'decimal:2', 'grand_total' => 'decimal:2', 'report' => 'array',
        ];
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(Register::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by')->withTrashed();
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by')->withTrashed();
    }

    public function sales(): HasMany
    {
        return $this->hasMany(PosSale::class);
    }

    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function auditLabel(): string
    {
        return $this->number ? "Rapport Z {$this->number}" : 'Session de caisse #'.$this->id;
    }
}
