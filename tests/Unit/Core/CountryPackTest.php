<?php

use App\Modules\Core\Countries\Belgium;
use App\Modules\Core\Countries\CountryRegistry;
use App\Modules\Core\Countries\France;

describe('Belgique', function () {
    $be = new Belgium;

    it('valide le numéro d\'entreprise BCE (modulo 97)', function () use ($be) {
        expect($be->isValidCompanyNumber('0403.170.701'))->toBeTrue()
            ->and($be->isValidCompanyNumber('BE 0403 170 701'))->toBeTrue()
            ->and($be->isValidCompanyNumber('403170701'))->toBeTrue() // ancien format à 9 chiffres
            ->and($be->isValidCompanyNumber('0403.170.702'))->toBeFalse()
            ->and($be->isValidCompanyNumber('2403.170.701'))->toBeFalse()
            ->and($be->isValidCompanyNumber('abc'))->toBeFalse();
    });

    it('normalise le numéro d\'entreprise et en déduit la TVA', function () use ($be) {
        expect($be->normalizeCompanyNumber('0403170701'))->toBe('0403.170.701')
            ->and($be->vatNumberFromCompanyNumber('0403.170.701'))->toBe('BE0403170701')
            ->and($be->isValidVatNumber('BE 0403.170.701'))->toBeTrue()
            ->and($be->isValidVatNumber('BE0403170702'))->toBeFalse();
    });

    it('propose les taux de TVA belges', function () use ($be) {
        expect(array_column($be->defaultVatRates(), 'rate'))->toBe(['21.00', '12.00', '6.00', '0.00']);
    });
});

describe('France', function () {
    $fr = new France;

    it('valide le SIREN et le SIRET (Luhn)', function () use ($fr) {
        expect($fr->isValidCompanyNumber('732 829 320'))->toBeTrue()
            ->and($fr->isValidCompanyNumber('732829321'))->toBeFalse()
            ->and(France::isValidSiret('732 829 320 00074'))->toBeTrue()
            ->and(France::isValidSiret('73282932000075'))->toBeFalse();
    });

    it('calcule et contrôle la clé du numéro de TVA intracommunautaire', function () use ($fr) {
        expect($fr->vatNumberFromCompanyNumber('732829320'))->toBe('FR44732829320')
            ->and($fr->isValidVatNumber('FR 44 732829320'))->toBeTrue()
            ->and($fr->isValidVatNumber('FR45732829320'))->toBeFalse();
    });

    it('propose les taux de TVA français', function () use ($fr) {
        expect(array_column($fr->defaultVatRates(), 'rate'))->toBe(['20.00', '10.00', '5.50', '2.10', '0.00']);
    });
});

it('résout les packs pays depuis la configuration', function () {
    $registry = app(CountryRegistry::class);

    expect($registry->codes())->toBe(['BE', 'FR'])
        ->and($registry->get('be'))->toBeInstanceOf(Belgium::class)
        ->and(fn () => $registry->get('DE'))->toThrow(InvalidArgumentException::class);
});
