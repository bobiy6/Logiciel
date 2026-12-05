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
 * - Lignes « margin » (biens d'occasion, régime de la marge) : le prix est toujours le prix final ;
 *   TVA = marge × taux / (100 + taux), marge = prix − coût d'achat (jamais négative par groupe).
 *   Ces lignes forment un groupe à part dans le récapitulatif (« margin » = true), jamais affiché au client.
 *
 * La TVA est arrondie une fois par taux (pas ligne par ligne). Les montants HTVA/TVA de chaque
 * ligne sont ensuite répartis pour que leur somme retombe exactement sur les totaux par taux
 * (utile aux exports comptables par compte).
 */
class DocumentCalculator
{
    /**
     * @param  list<array{quantity: mixed, unit_price: mixed, discount_percent?: mixed, vat_rate: mixed, vat_scheme?: ?string, unit_cost?: mixed}>  $lines
     * @return array{lines: list<array{total: string, net_amount: string, vat_amount: string}>, total_net: string, total_vat: string, total_gross: string, vat_breakdown: list<array{rate: string, base: string, vat: string, total: string}>}
     */
    public static function compute(array $lines, string $priceMode): array
    {
        $results = [];
        $groups = [];
        $costs = [];

        foreach ($lines as $i => $line) {
            $qty = BigDecimal::of(self::num($line['quantity'] ?? 1));
            $unit = BigDecimal::of(self::num($line['unit_price'] ?? 0));
            $discount = BigDecimal::of(self::num($line['discount_percent'] ?? 0));
            $total = $qty->multipliedBy($unit)
                ->multipliedBy(BigDecimal::of(100)->minus($discount))
                ->dividedBy(100, 6, RoundingMode::HalfUp)
                ->toScale(2, RoundingMode::HalfUp);
            $rate = BigDecimal::of(self::num($line['vat_rate'] ?? 0))->toScale(2, RoundingMode::HalfUp);
            $margin = ($line['vat_scheme'] ?? null) === 'margin';
            $key = ($margin ? 'M' : 'N').(string) $rate;

            $results[$i] = ['total' => $total];
            $costs[$i] = $margin ? $qty->multipliedBy(BigDecimal::of(self::num($line['unit_cost'] ?? 0)))->toScale(2, RoundingMode::HalfUp) : null;
            $groups[$key]['rate'] = $rate;
            $groups[$key]['margin'] = $margin;
            $groups[$key]['lines'][] = $i;
            $groups[$key]['sum'] = ($groups[$key]['sum'] ?? BigDecimal::zero())->plus($total);
        }

        $totalNet = $totalVat = $totalGross = BigDecimal::zero();
        $breakdown = [];
        // Taux normaux du plus élevé au plus bas, puis groupes « marge ».
        uasort($groups, fn ($a, $b) => [$a['margin'], -$a['rate']->toFloat()] <=> [$b['margin'], -$b['rate']->toFloat()]);

        foreach ($groups as $group) {
            $rate = $group['rate'];
            $factor = BigDecimal::one()->plus($rate->dividedBy(100, 6));

            if ($group['margin']) {
                $gross = $group['sum'];
                $cost = array_reduce($group['lines'], fn ($c, $i) => $c->plus($costs[$i]), BigDecimal::zero());
                $marginAmount = $gross->minus($cost);
                $vat = $marginAmount->isPositive()
                    ? $marginAmount->multipliedBy($rate)->dividedBy($rate->plus(100), 2, RoundingMode::HalfUp)
                    : BigDecimal::zero()->toScale(2);
                $net = $gross->minus($vat);

                $sumVat = BigDecimal::zero();
                $largest = null;
                foreach ($group['lines'] as $i) {
                    $lineMargin = $results[$i]['total']->minus($costs[$i]);
                    $lineVat = $lineMargin->isPositive() ? $lineMargin->multipliedBy($rate)->dividedBy($rate->plus(100), 2, RoundingMode::HalfUp) : BigDecimal::zero()->toScale(2);
                    $results[$i]['vat_amount'] = $lineVat;
                    $sumVat = $sumVat->plus($lineVat);
                    if ($largest === null || $results[$i]['total']->abs()->isGreaterThan($results[$largest]['total']->abs())) {
                        $largest = $i;
                    }
                }
                $results[$largest]['vat_amount'] = $results[$largest]['vat_amount']->plus($vat->minus($sumVat));
                foreach ($group['lines'] as $i) {
                    $results[$i]['net_amount'] = $results[$i]['total']->minus($results[$i]['vat_amount']);
                }

                $totalNet = $totalNet->plus($net);
                $totalVat = $totalVat->plus($vat);
                $totalGross = $totalGross->plus($gross);
                $breakdown[] = [
                    'rate' => (string) $rate, 'base' => (string) $net, 'vat' => (string) $vat, 'total' => (string) $gross,
                    'margin' => true, 'margin_base' => (string) ($marginAmount->isPositive() ? $marginAmount->minus($vat) : BigDecimal::zero()->toScale(2)),
                ];

                continue;
            }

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
