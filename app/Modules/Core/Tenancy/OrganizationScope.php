<?php

namespace App\Modules\Core\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Filtre global : ne renvoie que les lignes de l'organisation courante.
 * Sans organisation courante (et sans contournement explicite), ne renvoie rien.
 */
class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        $column = $model->qualifyColumn('organization_id');

        if (! $context->hasTenant()) {
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($column, $context->organizationId());
    }
}
