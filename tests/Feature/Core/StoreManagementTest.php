<?php

use App\Modules\Core\Models\Store;

beforeEach(function () {
    $this->org = provisionOrganization('Alpha');
    $this->manager = $this->org['manager'];
});

$valid = fn (array $over = []) => array_merge([
    'code' => 'lge', 'name' => 'Magasin Liège', 'country_code' => 'BE', 'legal_name' => 'Alpha SRL',
    'company_number' => '0403170701', 'street' => 'Place Saint-Lambert 1', 'postal_code' => '4000', 'city' => 'Liège',
    'vat_subject' => true, 'legal' => ['iban' => 'BE68539007547034'],
], $over);

it('crée un magasin belge, normalise les numéros et déduit la TVA', function () use ($valid) {
    $this->actingAs($this->manager)->post(route('stores.store'), $valid())->assertRedirect(route('stores.index'));

    $store = inTenant($this->org['organization'], fn () => Store::where('code', 'LGE')->first());
    expect($store->company_number)->toBe('0403.170.701')
        ->and($store->vat_number)->toBe('BE0403170701')
        ->and($store->timezone)->toBe('Europe/Brussels')
        ->and($store->legal)->toBe(['iban' => 'BE68539007547034']);
});

it('refuse un numéro d\'entreprise invalide', function () use ($valid) {
    $this->actingAs($this->manager)->post(route('stores.store'), $valid(['company_number' => '0403170702']))
        ->assertSessionHasErrors('company_number');
});

it('exige le SIRET pour un magasin français', function () use ($valid) {
    $this->actingAs($this->manager)->post(route('stores.store'), $valid([
        'code' => 'PAR', 'country_code' => 'FR', 'company_number' => '732829320', 'legal' => [],
    ]))->assertSessionHasErrors('legal.siret');

    $this->actingAs($this->manager)->post(route('stores.store'), $valid([
        'code' => 'PAR', 'country_code' => 'FR', 'company_number' => '732829320', 'legal' => ['siret' => '73282932000074', 'ape' => '9511Z'],
    ]))->assertSessionHasNoErrors();

    $store = inTenant($this->org['organization'], fn () => Store::where('code', 'PAR')->first());
    expect($store->vat_number)->toBe('FR44732829320')->and($store->timezone)->toBe('Europe/Paris');
});

it('refuse un pays non pris en charge', function () use ($valid) {
    $this->actingAs($this->manager)->post(route('stores.store'), $valid(['country_code' => 'DE']))
        ->assertSessionHasErrors('country_code');
});

it('ne permet pas de changer le pays d\'un magasin', function () use ($valid) {
    $store = $this->org['store'];

    $this->actingAs($this->manager)->put(route('stores.update', $store), $valid(['code' => 'BXL', 'country_code' => 'FR']))
        ->assertSessionHasNoErrors();
    expect($store->fresh()->country_code)->toBe('BE');

    inTenant($this->org['organization'], function () use ($store) {
        $store->country_code = 'FR';
        $store->save();
    });
})->throws(LogicException::class);

it('refuse un code de magasin en double dans la même organisation', function () use ($valid) {
    $this->actingAs($this->manager)->post(route('stores.store'), $valid(['code' => 'BXL']))->assertSessionHasErrors('code');
});

it('archive un magasin mais jamais le dernier actif', function () use ($valid) {
    $this->actingAs($this->manager)->delete(route('stores.destroy', $this->org['store']))->assertSessionHas('error');

    $this->actingAs($this->manager)->post(route('stores.store'), $valid());
    $this->actingAs($this->manager)->delete(route('stores.destroy', $this->org['store']))->assertSessionHas('success');

    expect(Store::withoutGlobalScopes()->withTrashed()->find($this->org['store']->id)->trashed())->toBeTrue();
});
