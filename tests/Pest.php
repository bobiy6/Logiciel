<?php

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\OrganizationProvisioner;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/**
 * Crée une organisation complète (grades par défaut, magasin, manager).
 *
 * @return array{organization: Organization, store: Store, manager: User}
 */
function provisionOrganization(string $name = 'Org Test', string $country = 'BE', ?string $managerEmail = null): array
{
    $store = $country === 'FR'
        ? ['code' => 'PAR', 'name' => 'Magasin Paris', 'legal_name' => "$name SAS", 'company_number' => '732829320', 'legal' => ['siret' => '73282932000074'], 'street' => '1 rue de Rivoli', 'postal_code' => '75001', 'city' => 'Paris']
        : ['code' => 'BXL', 'name' => 'Magasin Bruxelles', 'legal_name' => "$name SRL", 'company_number' => '0403.170.701', 'street' => 'Rue de la Loi 16', 'postal_code' => '1000', 'city' => 'Bruxelles'];

    return app(OrganizationProvisioner::class)->provision(
        ['name' => $name, 'country' => $country],
        $store,
        ['name' => 'Manager '.$name, 'email' => $managerEmail ?? 'manager-'.Str::slug($name).'@example.test', 'password' => 'Secret123456'],
    );
}

/**
 * Crée un utilisateur avec un grade dans une organisation.
 */
function userWithRole(Organization $organization, string $role, array $attributes = []): User
{
    return app(TenantContext::class)->run($organization, function () use ($organization, $role, $attributes) {
        $user = User::factory()->create(['organization_id' => $organization->id] + $attributes);
        $user->assignRole($role);
        $user->stores()->attach(Store::query()->pluck('id'));

        return $user->fresh();
    });
}

/**
 * Exécute un bloc dans le contexte d'une organisation.
 */
function inTenant(Organization $organization, Closure $callback): mixed
{
    return app(TenantContext::class)->run($organization, $callback);
}
