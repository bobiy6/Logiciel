<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Permissions\DefaultRoles;
use App\Modules\Core\Permissions\PermissionRegistry;
use App\Modules\Core\Tenancy\TenantContext;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Aligne la base sur le catalogue de droits défini dans le code.
 * Idempotent : peut être lancé à chaque déploiement.
 */
class PermissionSynchronizer
{
    public function __construct(private readonly TenantContext $context) {}

    public function syncPermissions(): void
    {
        $guard = config('auth.defaults.guard');
        $wanted = PermissionRegistry::all();

        foreach ($wanted as $name) {
            Permission::findOrCreate($name, $guard);
        }

        // Les droits retirés du catalogue sont supprimés (et donc retirés de tous les grades).
        Permission::query()->where('guard_name', $guard)->whereNotIn('name', $wanted)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Crée les grades par défaut manquants d'une organisation et redonne
     * tous les droits au grade manager. Ne touche pas aux grades modifiés par le manager.
     */
    public function syncOrganizationRoles(Organization $organization): void
    {
        $this->context->run($organization, function () use ($organization) {
            $guard = config('auth.defaults.guard');

            foreach (DefaultRoles::definitions() as $name => $def) {
                $role = Role::query()->where('organization_id', $organization->id)
                    ->where('name', $name)->where('guard_name', $guard)->first();

                if (! $role) {
                    $role = Role::create([
                        'name' => $name,
                        'label' => $def['label'],
                        'description' => $def['description'],
                        'is_system' => $name === DefaultRoles::MANAGER,
                        'guard_name' => $guard,
                        'organization_id' => $organization->id,
                    ]);
                    $role->syncPermissions($def['permissions'] === '*' ? PermissionRegistry::all() : $def['permissions']);
                } elseif ($name === DefaultRoles::MANAGER) {
                    $role->syncPermissions(PermissionRegistry::all());
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function syncAll(): void
    {
        $this->syncPermissions();

        $this->context->withoutTenant(fn () => Organization::query()->orderBy('id')->get())
            ->each(fn (Organization $org) => $this->syncOrganizationRoles($org));
    }
}
