<?php

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\Hash;

$args = [
    '--country' => 'FR', '--org-name' => 'Répar Express', '--store-name' => 'Répar Express Lyon', '--store-code' => 'lyo',
    '--company-number' => '732829320', '--siret' => '73282932000074', '--city' => 'Lyon',
    '--manager-name' => 'Alice', '--manager-email' => 'alice@example.test', '--manager-password' => 'MotDePasse123',
    '--features' => 'points,contracts', '--disable-features' => 'pos',
];

it('initialise une installation complète', function () use ($args) {
    $this->artisan('atelier:install', $args)->assertSuccessful()->expectsOutputToContain('MANAGER_EMAIL=alice@example.test');

    $org = app(TenantContext::class)->withoutTenant(fn () => Organization::sole());
    inTenant($org, function () {
        $store = Store::sole();
        expect($store->country_code)->toBe('FR')
            ->and($store->code)->toBe('LYO')
            ->and($store->vat_number)->toBe('FR44732829320')
            ->and($store->legal['siret'])->toBe('73282932000074');

        $manager = User::sole();
        expect($manager->isManager())->toBeTrue()
            ->and(Hash::check('MotDePasse123', $manager->password))->toBeTrue();

        $features = app(FeatureManager::class);
        expect($features->enabled('points'))->toBeTrue()
            ->and($features->enabled('contracts'))->toBeTrue()
            ->and($features->enabled('pos'))->toBeFalse();
    });
});

it('peut être relancée sans rien dupliquer', function () use ($args) {
    $this->artisan('atelier:install', $args)->assertSuccessful();
    $this->artisan('atelier:install', $args)->assertSuccessful()->expectsOutputToContain('déjà initialisée');

    expect(app(TenantContext::class)->withoutTenant(fn () => Organization::count()))->toBe(1)
        ->and(User::withoutGlobalScopes()->count())->toBe(1);
});

it('génère un mot de passe manager si aucun n\'est fourni', function () {
    $this->artisan('atelier:install', ['--manager-email' => 'bob@example.test'])
        ->assertSuccessful()
        ->expectsOutputToContain('MANAGER_PASSWORD=');
});

it('refuse un pays non pris en charge', function () {
    $this->artisan('atelier:install', ['--country' => 'DE', '--manager-email' => 'x@example.test'])->assertFailed();
});
