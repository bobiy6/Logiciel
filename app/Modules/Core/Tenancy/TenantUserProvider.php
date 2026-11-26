<?php

namespace App\Modules\Core\Tenancy;

use Illuminate\Auth\EloquentUserProvider;

/**
 * L'authentification a lieu avant que l'organisation soit connue : ce provider
 * recherche l'utilisateur sans le filtre d'organisation. L'organisation de
 * l'utilisateur devient ensuite le contexte courant (middleware SetTenantContext).
 */
class TenantUserProvider extends EloquentUserProvider
{
    protected function newModelQuery($model = null)
    {
        return parent::newModelQuery($model)->withoutGlobalScope(OrganizationScope::class);
    }
}
