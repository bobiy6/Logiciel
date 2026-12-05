<?php

namespace App\Modules\Pos\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Entrée ou sortie d'espèces hors vente (dépôt en banque, achat de petit matériel…). */
class CashMovement extends Model
{
    use BelongsToOrganization, BelongsToStore;

    public const UPDATED_AT = null;

    public const TYPES = ['in' => 'Entrée', 'out' => 'Sortie'];

    protected $fillable = ['store_id', 'register_session_id', 'type', 'amount', 'reason', 'user_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
