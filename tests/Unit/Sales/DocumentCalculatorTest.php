<?php

use App\Modules\Sales\Support\DocumentCalculator;
use Brick\Math\BigDecimal;

it('calcule une facture TVA comprise sans écart d\'arrondi', function () {
    $r = DocumentCalculator::compute([
        ['quantity' => 3, 'unit_price' => '129', 'vat_rate' => '21'],
        ['quantity' => 1, 'unit_price' => '10', 'vat_rate' => '6'],
        ['quantity' => 1, 'unit_price' => '0.99', 'discount_percent' => 10, 'vat_rate' => '21'],
    ], 'gross');

    expect($r['total_gross'])->toBe('397.89')
        ->and($r['total_net'])->toBe('330.00')
        ->and($r['total_vat'])->toBe('67.89')
        ->and($r['vat_breakdown'][0])->toMatchArray(['rate' => '21.00', 'base' => '320.57', 'vat' => '67.32', 'total' => '387.89'])
        ->and($r['vat_breakdown'][1])->toMatchArray(['rate' => '6.00', 'base' => '9.43', 'vat' => '0.57']);

    // La somme des lignes retombe exactement sur les totaux par taux.
    expect(bcadd_safe($r['lines'][0]['net_amount'], $r['lines'][2]['net_amount']))->toBe('320.57')
        ->and(bcadd_safe($r['lines'][0]['vat_amount'], $r['lines'][2]['vat_amount']))->toBe('67.32');
});

it('calcule une facture hors TVA (client professionnel)', function () {
    $r = DocumentCalculator::compute([
        ['quantity' => 2, 'unit_price' => '106.6116', 'vat_rate' => '21'],
        ['quantity' => '1.5', 'unit_price' => '40', 'vat_rate' => '21'],
    ], 'net');

    expect($r['total_net'])->toBe('273.22')->and($r['total_vat'])->toBe('57.38')->and($r['total_gross'])->toBe('330.60');
});

it('gère les lignes négatives (déduction d\'acompte)', function () {
    $r = DocumentCalculator::compute([
        ['quantity' => 1, 'unit_price' => '200', 'vat_rate' => '21'],
        ['quantity' => -1, 'unit_price' => '60', 'vat_rate' => '21'],
    ], 'gross');

    expect($r['total_gross'])->toBe('140.00')->and($r['total_net'])->toBe('115.70');
});

it('convertit un prix TVAC en HTVA', function () {
    expect(DocumentCalculator::convertUnitPrice('129', '21', 'gross', 'net'))->toBe('106.6116')
        ->and(DocumentCalculator::convertUnitPrice('100', '20', 'net', 'gross'))->toBe('120.0000');
});

function bcadd_safe(string $a, string $b): string
{
    return (string) BigDecimal::of($a)->plus($b);
}

it('calcule la TVA sur la marge pour les biens d\'occasion', function () {
    $r = DocumentCalculator::compute([
        ['quantity' => 1, 'unit_price' => '349', 'vat_rate' => '21', 'vat_scheme' => 'margin', 'unit_cost' => '200'],
    ], 'gross');
    expect($r['total_gross'])->toBe('349.00')->and($r['total_vat'])->toBe('25.86')->and($r['total_net'])->toBe('323.14')
        ->and($r['vat_breakdown'][0]['margin'])->toBeTrue();
});

it('ne calcule aucune TVA sur une marge négative, même en mode hors TVA', function () {
    $r = DocumentCalculator::compute([
        ['quantity' => 1, 'unit_price' => '150', 'vat_rate' => '21', 'vat_scheme' => 'margin', 'unit_cost' => '200'],
        ['quantity' => 1, 'unit_price' => '100', 'vat_rate' => '21'],
    ], 'net');
    expect($r['total_vat'])->toBe('21.00')->and($r['total_gross'])->toBe('271.00');
});
