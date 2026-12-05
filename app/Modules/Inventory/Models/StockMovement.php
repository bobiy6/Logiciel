<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use App\Modules\Sales\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Mouvement de stock : ajout seul (trigger PostgreSQL). */
class StockMovement extends Model
{
    use BelongsToOrganization, BelongsToStore;

    public const UPDATED_AT = null;

    public const TYPES = [
        'initial' => 'Stock initial',
        'receipt' => 'Réception fournisseur',
        'sale' => 'Vente',
        'return' => 'Retour client',
        'ticket_use' => 'Utilisé en réparation',
        'adjustment' => 'Correction d\'inventaire',
        'transfer_in' => 'Transfert reçu',
        'transfer_out' => 'Transfert envoyé',
        'buyback' => 'Rachat d\'occasion',
    ];

    protected $fillable = ['store_id', 'product_id', 'type', 'quantity', 'balance_after', 'unit_cost', 'source_type', 'source_id', 'reference', 'notes', 'user_id'];

    protected $hidden = ['unit_cost'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'balance_after' => 'decimal:3', 'unit_cost' => 'decimal:4', 'created_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
