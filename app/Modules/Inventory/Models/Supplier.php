<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Sales\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use Auditable, BelongsToOrganization, SoftDeletes;

    protected $fillable = [
        'name', 'contact_name', 'email', 'phone', 'website', 'vat_number', 'street', 'postal_code', 'city', 'country_code',
        'customer_account', 'payment_terms_days', 'lead_time_days', 'notes', 'is_active',
    ];

    protected $attributes = ['country_code' => 'BE', 'is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('name ILIKE ?', [$like])->orWhereRaw('contact_name ILIKE ?', [$like])->orWhereRaw('email ILIKE ?', [$like]));
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
