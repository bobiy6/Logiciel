<?php

namespace App\Modules\Core\Tenancy;

use App\Modules\Core\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pour les tables liées à un lieu (tickets, caisse, stock...). À combiner avec
 * BelongsToOrganization. Remplit store_id avec le magasin courant si absent.
 */
trait BelongsToStore
{
    public static function bootBelongsToStore(): void
    {
        static::creating(function ($model) {
            if (empty($model->store_id)) {
                $model->store_id = app(TenantContext::class)->storeId();
            }
        });
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function scopeForCurrentStore(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('store_id'), app(TenantContext::class)->storeId());
    }
}
