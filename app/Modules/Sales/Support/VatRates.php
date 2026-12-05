<?php

namespace App\Modules\Sales\Support;

use App\Modules\Core\Models\Store;

/**
 * Taux de TVA applicables dans un magasin (fournis par le pack pays du magasin).
 */
class VatRates
{
    /** @return array<string, array{code: string, label: string, rate: string}> */
    public static function for(Store $store): array
    {
        return collect($store->country()->defaultVatRates())->keyBy('code')->all();
    }

    public static function rate(Store $store, string $code): string
    {
        $rates = self::for($store);

        return $rates[$code]['rate'] ?? $rates['standard']['rate'] ?? '0.00';
    }

    /** @return list<array{code: string, label: string, rate: string}> pour les listes déroulantes */
    public static function options(Store $store): array
    {
        return array_values(self::for($store));
    }
}
