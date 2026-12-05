<?php

namespace App\Modules\Sales\Support;

use App\Modules\Core\Models\Store;
use App\Modules\Workshop\Models\Customer;

/**
 * Régime de TVA d'un document : normal, franchise (magasin non assujetti),
 * intra_eu (client professionnel d'un autre État membre, autoliquidation) ou export.
 */
class VatRegime
{
    public const LABELS = [
        'normal' => 'TVA normale',
        'intra_eu' => 'Autoliquidation (client UE)',
        'export' => 'Exportation hors UE',
        'franchise' => 'Franchise de TVA',
    ];

    public const EU = ['AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK'];

    public static function detect(Store $store, ?Customer $customer): string
    {
        if (! $store->vat_subject) {
            return 'franchise';
        }

        $vatCountry = self::vatNumberCountry($customer?->vat_number);
        if ($customer?->type === 'company' && $vatCountry && $vatCountry !== $store->country_code && in_array($vatCountry, self::EU, true)) {
            return 'intra_eu';
        }

        return 'normal';
    }

    public static function vatNumberCountry(?string $vatNumber): ?string
    {
        $prefix = strtoupper(substr(preg_replace('/\s+/', '', (string) $vatNumber), 0, 2));
        if (! preg_match('/^[A-Z]{2}$/', $prefix)) {
            return null;
        }

        return $prefix === 'EL' ? 'GR' : $prefix;
    }

    /** Dans un régime sans TVA, tous les taux sont forcés à zéro. */
    public static function chargesVat(string $regime): bool
    {
        return $regime === 'normal';
    }
}
