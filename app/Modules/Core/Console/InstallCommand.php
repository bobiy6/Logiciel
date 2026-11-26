<?php

namespace App\Modules\Core\Console;

use App\Modules\Core\Countries\CountryRegistry;
use App\Modules\Core\Features\FeatureRegistry;
use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\OrganizationProvisioner;
use App\Modules\Core\Services\PermissionSynchronizer;
use App\Modules\Core\Tenancy\OrganizationScope;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Données de départ d'une installation : droits, première organisation, premier magasin, manager.
 * Idempotente : si l'organisation existe déjà (même nom) ou si l'e-mail du manager est déjà
 * utilisé, rien n'est recréé — seuls les droits et grades par défaut sont resynchronisés.
 */
class InstallCommand extends Command
{
    protected $signature = 'atelier:install
        {--country=BE : Pays du magasin (BE ou FR)}
        {--org-name= : Nom de l\'organisation (société)}
        {--store-name= : Nom du magasin}
        {--store-code=MAG1 : Code court du magasin}
        {--legal-name= : Raison sociale (par défaut : nom de l\'organisation)}
        {--legal-form= : Forme juridique (SRL, SAS...)}
        {--company-number= : Numéro d\'entreprise (BCE) ou SIREN}
        {--vat-number= : Numéro de TVA}
        {--siret= : SIRET (France)}
        {--store-email= : E-mail du magasin}
        {--store-phone= : Téléphone du magasin}
        {--street= : Rue et numéro}
        {--postal-code= : Code postal}
        {--city= : Ville}
        {--manager-name= : Nom du manager}
        {--manager-email= : E-mail du manager}
        {--manager-password= : Mot de passe du manager (généré si vide)}
        {--features= : Options activées, séparées par des virgules (ex. points,contracts)}
        {--disable-features= : Options désactivées, séparées par des virgules}';

    protected $description = 'Initialise les données de départ (organisation, magasin, manager). Relançable sans risque.';

    public function handle(PermissionSynchronizer $sync, OrganizationProvisioner $provisioner, CountryRegistry $countries, TenantContext $context): int
    {
        $sync->syncPermissions();

        $country = strtoupper((string) $this->option('country'));
        if (! $countries->has($country)) {
            $this->error("Pays non pris en charge : {$country}. Valeurs possibles : ".implode(', ', $countries->codes()));

            return self::FAILURE;
        }

        $orgName = $this->option('org-name') ?: 'Mon magasin';
        $managerEmail = mb_strtolower((string) $this->option('manager-email'));

        if (! filter_var($managerEmail, FILTER_VALIDATE_EMAIL)) {
            $this->error('--manager-email est obligatoire et doit être une adresse e-mail valide.');

            return self::FAILURE;
        }

        $existingOrg = $context->withoutTenant(fn () => Organization::where('name', $orgName)->first());
        $existingUser = User::withoutGlobalScope(OrganizationScope::class)->where('email', $managerEmail)->first();

        if ($existingOrg || $existingUser) {
            $sync->syncAll();
            $this->info('Installation déjà initialisée : organisation et manager conservés, droits resynchronisés.');
            $this->line('MANAGER_EMAIL='.($existingUser?->email ?? $managerEmail));

            return self::SUCCESS;
        }

        $pack = $countries->get($country);
        $companyNumber = (string) $this->option('company-number');
        if ($companyNumber !== '' && ! $pack->isValidCompanyNumber($companyNumber)) {
            $this->warn($pack->companyNumberLabel().' invalide : à corriger dans la fiche du magasin.');
        }

        $password = $this->option('manager-password') ?: Str::password(16, symbols: false);

        $features = [];
        foreach (array_filter(explode(',', (string) $this->option('features'))) as $key) {
            if (FeatureRegistry::exists(trim($key))) {
                $features[trim($key)] = true;
            }
        }
        foreach (array_filter(explode(',', (string) $this->option('disable-features'))) as $key) {
            if (FeatureRegistry::exists(trim($key))) {
                $features[trim($key)] = false;
            }
        }

        $legal = array_filter(['siret' => $this->option('siret')]);

        $result = $provisioner->provision(
            ['name' => $orgName, 'email' => $this->option('store-email'), 'phone' => $this->option('store-phone'), 'country' => $country],
            [
                'code' => strtoupper((string) $this->option('store-code')),
                'name' => $this->option('store-name') ?: $orgName,
                'legal_name' => $this->option('legal-name') ?: $orgName,
                'legal_form' => $this->option('legal-form'),
                'company_number' => $companyNumber !== '' ? $pack->normalizeCompanyNumber($companyNumber) : null,
                'vat_number' => $this->option('vat-number')
                    ? $pack->normalizeVatNumber($this->option('vat-number'))
                    : ($companyNumber !== '' ? $pack->vatNumberFromCompanyNumber($companyNumber) : null),
                'email' => $this->option('store-email'),
                'phone' => $this->option('store-phone'),
                'street' => $this->option('street'),
                'postal_code' => $this->option('postal-code'),
                'city' => $this->option('city'),
                'legal' => $legal,
            ],
            ['name' => $this->option('manager-name') ?: 'Manager', 'email' => $managerEmail, 'password' => $password],
            $features,
        );

        $this->info("Organisation « {$result['organization']->name} » créée ({$pack->name()}).");
        $this->line('MANAGER_EMAIL='.$result['manager']->email);
        $this->line('MANAGER_PASSWORD='.$password);

        return self::SUCCESS;
    }
}
