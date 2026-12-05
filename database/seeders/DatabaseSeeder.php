<?php

namespace Database\Seeders;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\OrganizationProvisioner;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Données de démonstration pour le développement local UNIQUEMENT
 * (mot de passe « password » pour tous les comptes). En production, utiliser atelier:install.
 */
class DatabaseSeeder extends Seeder
{
    public function run(OrganizationProvisioner $provisioner, TenantContext $context): void
    {
        // Après un migrate:fresh, le cache des droits (Redis) peut pointer vers des ids qui n'existent plus.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if (app()->isProduction()) {
            $this->command?->error('Seeder de démonstration refusé en production.');

            return;
        }

        if ($context->withoutTenant(fn () => Organization::where('slug', 'demo-bruxelles')->exists())) {
            $this->command?->info('Données de démonstration déjà présentes.');

            return;
        }

        $be = $provisioner->provision(
            ['name' => 'Demo Bruxelles', 'country' => 'BE', 'email' => 'contact@demo-bxl.test'],
            ['code' => 'BXL', 'name' => 'Atelier Bruxelles', 'legal_name' => 'Demo Bruxelles SRL', 'legal_form' => 'SRL',
                'company_number' => '0403.170.701', 'vat_number' => 'BE0403170701',
                'street' => 'Rue de la Loi 16', 'postal_code' => '1000', 'city' => 'Bruxelles', 'email' => 'bxl@demo.test'],
            ['name' => 'Marie Manager', 'email' => 'manager@demo.test', 'password' => 'password'],
        );

        $context->run($be['organization'], function () use ($be, $context) {
            foreach ([
                'accounting' => ['Claire Compta', 'compta@demo.test'],
                'technician' => ['Thomas Technicien', 'tech@demo.test'],
                'sales' => ['Victor Vendeur', 'vente@demo.test'],
            ] as $role => [$name, $email]) {
                $user = User::create(['name' => $name, 'email' => $email, 'password' => 'password', 'current_store_id' => $be['store']->id]);
                $user->assignRole($role);
                $user->stores()->attach($be['store']->id);
            }

            $context->setStore($be['store']);
            $this->call(WorkshopDemoSeeder::class, false, ['store' => $be['store']]);
            $this->call(SalesDemoSeeder::class, false, ['store' => $be['store']]);
            $this->call(InventoryDemoSeeder::class, false, ['store' => $be['store']]);
            $this->call(Phase5DemoSeeder::class, false, ['store' => $be['store']]);
        });

        $provisioner->provision(
            ['name' => 'Demo Paris', 'country' => 'FR'],
            ['code' => 'PAR', 'name' => 'Atelier Paris', 'legal_name' => 'Demo Paris SAS', 'legal_form' => 'SAS',
                'company_number' => '732829320', 'vat_number' => 'FR44732829320', 'legal' => ['siret' => '73282932000074', 'ape' => '9511Z'],
                'street' => '1 rue de Rivoli', 'postal_code' => '75001', 'city' => 'Paris'],
            ['name' => 'Paul Manager', 'email' => 'manager-fr@demo.test', 'password' => 'password'],
        );

        $this->command?->info('Démo : manager@demo.test / password (Belgique), manager-fr@demo.test / password (France).');
    }
}
