<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Permissions\DefaultRoles;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Grade. Chaque grade appartient à une organisation (colonne organization_id,
 * gérée par le mode « teams » de spatie/laravel-permission).
 *
 * Pas de scope global ici : le cache de permissions de spatie doit voir tous les grades.
 * Les écrans utilisent donc toujours Role::forCurrentOrganization() (testé).
 */
class Role extends SpatieRole
{
    protected $fillable = ['name', 'label', 'description', 'is_system', 'guard_name', 'organization_id'];

    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    public function scopeForCurrentOrganization(Builder $query): Builder
    {
        $organizationId = app(TenantContext::class)->organizationId();

        return $organizationId === null
            ? $query->whereRaw('1 = 0')
            : $query->where('organization_id', $organizationId);
    }

    public function isManager(): bool
    {
        return $this->name === DefaultRoles::MANAGER;
    }

    public function auditLabel(): string
    {
        return $this->label;
    }
}
