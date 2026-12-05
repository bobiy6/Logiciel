<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use Auditable, BelongsToOrganization, SoftDeletes;

    public const TYPES = ['goods' => 'Article / pièce', 'service' => "Main-d'œuvre / service"];

    protected $fillable = ['type', 'sku', 'barcode', 'name', 'description', 'category', 'brand', 'price', 'vat_code', 'cost_price', 'is_active'];

    /** Le prix d'achat n'est jamais sérialisé : on l'ajoute explicitement si l'utilisateur a le droit. */
    protected $hidden = ['cost_price'];

    protected $attributes = ['type' => 'goods', 'vat_code' => 'standard', 'is_active' => true];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'cost_price' => 'decimal:4', 'is_active' => 'boolean'];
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
