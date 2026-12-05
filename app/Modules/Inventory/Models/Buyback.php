<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Product;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Rachat d'un objet d'occasion = ligne du registre de police. Figé par trigger après création
 * (seuls le suivi de revente et les notes changent), jamais supprimé.
 */
class Buyback extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore;

    public const CONDITIONS = ['as_new' => 'Comme neuf', 'good' => 'Bon état', 'fair' => 'État correct', 'for_parts' => 'Pour pièces'];

    protected $fillable = [
        'customer_id', 'seller_name', 'seller_address', 'seller_birth_date', 'id_type', 'id_number', 'id_expires_at',
        'device_type', 'brand', 'model', 'serial_number', 'imei', 'description', 'condition', 'accessories',
        'purchase_price', 'payment_method', 'purchased_at', 'notes',
    ];

    /** Numéro de pièce d'identité : chiffré, jamais sérialisé (droit buybacks.view_identity). */
    protected $hidden = ['id_number', 'id_photo_path', 'signature_path', 'seller_birth_date'];

    protected function casts(): array
    {
        return [
            'id_number' => 'encrypted',
            'seller_birth_date' => 'date',
            'id_expires_at' => 'date',
            'purchase_price' => 'decimal:2',
            'purchased_at' => 'datetime',
            'sold_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function soldInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'sold_invoice_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function label(): string
    {
        return trim(implode(' ', array_filter([$this->brand, $this->model]))) ?: mb_substr($this->description, 0, 60);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('number ILIKE ?', [$like])
            ->orWhereRaw('seller_name ILIKE ?', [$like])
            ->orWhereRaw("coalesce(brand,'') || ' ' || coalesce(model,'') ILIKE ?", [$like])
            ->orWhere('imei', $term)->orWhere('serial_number', $term));
    }

    public function auditLabel(): string
    {
        return $this->number;
    }
}
