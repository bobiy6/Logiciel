<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Inventory\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use Auditable, BelongsToOrganization, SoftDeletes;

    public const TYPES = ['goods' => 'Article / pièce', 'service' => "Main-d'œuvre / service"];

    public const VAT_SCHEMES = ['normal' => 'TVA normale', 'margin' => "Régime de la marge (bien d'occasion)"];

    protected $fillable = [
        'type', 'sku', 'barcode', 'name', 'description', 'category', 'brand', 'price', 'vat_code', 'vat_scheme', 'track_stock',
        'cost_price', 'supplier_id', 'supplier_sku', 'is_active', 'points_credit', 'payable_with_points',
    ];

    /** Le prix d'achat n'est jamais sérialisé : on l'ajoute explicitement si l'utilisateur a le droit. */
    protected $hidden = ['cost_price'];

    protected $attributes = ['type' => 'goods', 'vat_code' => 'standard', 'vat_scheme' => 'normal', 'track_stock' => false, 'is_active' => true];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'cost_price' => 'decimal:4', 'is_active' => 'boolean', 'track_stock' => 'boolean', 'points_credit' => 'decimal:2', 'payable_with_points' => 'boolean'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function isMargin(): bool
    {
        return $this->vat_scheme === 'margin';
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
            $q->whereRaw('name ILIKE ?', [$like])
                ->orWhereRaw('sku ILIKE ?', [$like])
                ->orWhereRaw('brand ILIKE ?', [$like])
                ->orWhere('barcode', $term);
        });
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
