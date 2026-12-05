<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Countries\CountryRegistry;
use App\Modules\Core\Events\OrganizationProvisioned;
use App\Modules\Core\Features\FeatureRegistry;
use App\Modules\Core\Models\FeatureFlag;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Permissions\DefaultRoles;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crée une organisation complète (grades, options, premier magasin, manager).
 * Utilisé par l'installation (atelier:install) et, plus tard, par l'inscription SaaS.
 */
class OrganizationProvisioner
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PermissionSynchronizer $permissions,
        private readonly CountryRegistry $countries,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, email?: string|null, phone?: string|null, country: string}  $org
     * @param  array<string, mixed>  $store  attributs du premier magasin
     * @param  array{name: string, email: string, password: string}  $manager
     * @param  array<string, bool>  $features
     * @return array{organization: Organization, store: Store, manager: User}
     */
    public function provision(array $org, array $store, array $manager, array $features = []): array
    {
        $pack = $this->countries->get($org['country']);

        return DB::transaction(function () use ($org, $store, $manager, $features, $pack) {
            $organization = $this->context->withoutTenant(fn () => Organization::create([
                'name' => $org['name'],
                'slug' => $this->uniqueSlug($org['name']),
                'email' => $org['email'] ?? null,
                'phone' => $org['phone'] ?? null,
                'default_country' => $pack->code(),
                'locale' => $pack->defaultLocale(),
                'timezone' => $pack->defaultTimezone(),
            ]));

            $this->permissions->syncPermissions();
            $this->permissions->syncOrganizationRoles($organization);

            return $this->context->run($organization, function () use ($organization, $store, $manager, $features, $pack) {
                foreach (FeatureRegistry::all() as $key => $def) {
                    FeatureFlag::create(['key' => $key, 'enabled' => $features[$key] ?? $def['default']]);
                }

                $storeModel = Store::create(array_merge([
                    'code' => 'MAG1',
                    'country_code' => $pack->code(),
                    'locale' => $pack->defaultLocale(),
                    'timezone' => $pack->defaultTimezone(),
                    'currency' => $pack->currency(),
                    'legal' => [],
                ], $store, ['country_code' => $pack->code()]));

                // Numéro de TVA déduit du numéro d'entreprise quand le pays le permet (BE, FR).
                if (! $storeModel->vat_number && ($storeModel->vat_subject ?? true) && $storeModel->company_number) {
                    $storeModel->update(['vat_number' => $pack->vatNumberFromCompanyNumber($storeModel->company_number)]);
                }
                $storeModel->refresh();

                $user = new User([
                    'name' => $manager['name'],
                    'email' => $manager['email'],
                    'password' => $manager['password'],
                    'current_store_id' => $storeModel->id,
                ]);
                $user->email_verified_at = now();
                $user->save();
                $user->assignRole(DefaultRoles::MANAGER);
                $user->stores()->attach($storeModel->id);

                event(new OrganizationProvisioned($organization, $storeModel));

                $this->audit->log('organization.provisioned', $organization, null, [
                    'country' => $pack->code(),
                    'store' => $storeModel->name,
                    'manager' => $user->email,
                ]);

                return ['organization' => $organization, 'store' => $storeModel, 'manager' => $user];
            });
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'organisation';
        $slug = $base;
        $i = 2;

        while ($this->context->withoutTenant(fn () => Organization::where('slug', $slug)->exists())) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}
