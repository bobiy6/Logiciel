<?php

namespace App\Modules\Sales\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Calcul des montants d'un devis ou d'une facture, en décimal exact (jamais de float).
 *
 * - Mode « gross » (prix TVA comprise, clients particuliers) : les totaux TVAC des lignes font foi ;
 *   par taux, base HTVA = TVAC / (1 + taux), TVA = TVAC − base.
 * - Mode « net » (prix HTVA, clients professionnels) : par taux, TVA = base × taux.
 *
 * La TVA est arrondie une fois par taux (pas ligne par ligne). Les montants HTVA/TVA de chaque
 * ligne sont ensuite répartis pour que leur somme retombe exactement sur les totaux par taux
 * (utile aux exports comptables par compte).
 */
class DocumentCalculator
{
    /**
     * @param  list<array{quantity: mixed, unit_price: mixed, discount_percent?: mixed, vat_rate: mixed}>  $lines
     * @return array{lines: list<array{total: string, net_amount: string, vat_amount: string}>, total_net: string, total_vat: string, total_gross: string, vat_breakdown: list<array{rate: string, base: string, vat: string, total: string}>}
     */
    public static function compute(array $lines, string $priceMode): array
    {
        $results = [];
        $groups = [];

        foreach ($lines as $i => $line) {
            $qty = BigDecimal::of(self::num($line['quantity'] ?? 1));
            $unit = BigDecimal::of(self::num($line['unit_price'] ?? 0));
            $discount = BigDecimal::of(self::num($line['discount_percent'] ?? 0));
            $total = $qty->multipliedBy($unit)
                ->multipliedBy(BigDecimal::of(100)->minus($discount))
                ->dividedBy(100, 6, RoundingMode::HalfUp)
                ->toScale(2, RoundingMode::HalfUp);
            $rate = BigDecimal::of(self::num($line['vat_rate'] ?? 0))->toScale(2, RoundingMode::HalfUp);

            $results[$i] = ['total' => $total];
            $groups[(string) $rate]['rate'] = $rate;
            $groups[(string) $rate]['lines'][] = $i;
            $groups[(string) $rate]['sum'] = ($groups[(string) $rate]['sum'] ?? BigDecimal::zero())->plus($total);
        }

        $totalNet = $totalVat = $totalGross = BigDecimal::zero();
        $breakdown = [];
        ksort($groups, SORT_NUMERIC);

        foreach (array_reverse($groups, true) as $group) {
            $rate = $group['rate'];
            $factor = BigDecimal::one()->plus($rate->dividedBy(100, 6));

            if ($priceMode === 'gross') {
                $gross = $group['sum'];
                $net = $gross->dividedBy($factor, 2, RoundingMode::HalfUp);
                $vat = $gross->minus($net);
            } else {
                $net = $group['sum'];
                $vat = $net->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HalfUp);
                $gross = $net->plus($vat);
            }

            // Répartition ligne par ligne, l'écart d'arrondi va sur la ligne la plus importante.
            $sumNet = $sumVat = BigDecimal::zero();
            $largest = null;
            foreach ($group['lines'] as $i) {
                $lineTotal = $results[$i]['total'];
                $lineNet = $priceMode === 'gross' ? $lineTotal->dividedBy($factor, 2, RoundingMode::HalfUp) : $lineTotal;
                $lineVat = $priceMode === 'gross' ? $lineTotal->minus($lineNet) : $lineNet->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HalfUp);
                $results[$i]['net_amount'] = $lineNet;
                $results[$i]['vat_amount'] = $lineVat;
                $sumNet = $sumNet->plus($lineNet);
                $sumVat = $sumVat->plus($lineVat);
                if ($largest === null || $lineTotal->abs()->isGreaterThan($results[$largest]['total']->abs())) {
                    $largest = $i;
                }
            }
            if ($largest !== null) {
                $results[$largest]['net_amount'] = $results[$largest]['net_amount']->plus($net->minus($sumNet));
                $results[$largest]['vat_amount'] = $results[$largest]['vat_amount']->plus($vat->minus($sumVat));
            }

            $totalNet = $totalNet->plus($net);
            $totalVat = $totalVat->plus($vat);
            $totalGross = $totalGross->plus($gross);
            $breakdown[] = ['rate' => (string) $rate, 'base' => (string) $net, 'vat' => (string) $vat, 'total' => (string) $gross];
        }

        ksort($results);

        return [
            'lines' => array_map(fn ($r) => array_map('strval', $r), array_values($results)),
            'total_net' => (string) $totalNet,
            'total_vat' => (string) $totalVat,
            'total_gross' => (string) $totalGross,
            'vat_breakdown' => $breakdown,
        ];
    }

    /** Montant d'une ligne converti d'un mode de prix à l'autre (4 décimales). */
    public static function convertUnitPrice(string $price, string $rate, string $from, string $to): string
    {
        if ($from === $to) {
            return (string) BigDecimal::of(self::num($price))->toScale(4, RoundingMode::HalfUp);
        }
        $factor = BigDecimal::one()->plus(BigDecimal::of(self::num($rate))->dividedBy(100, 6));
        $value = BigDecimal::of(self::num($price));

        return (string) ($to === 'net'
            ? $value->dividedBy($factor, 4, RoundingMode::HalfUp)
            : $value->multipliedBy($factor)->toScale(4, RoundingMode::HalfUp));
    }

    private static function num(mixed $value): string
    {
        $value = str_replace([' ', ','], ['', '.'], trim((string) $value));

        return is_numeric($value) ? $value : '0';
    }
}
