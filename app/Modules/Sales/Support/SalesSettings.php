<?php

namespace App\Modules\Sales\Support;

use App\Modules\Core\Countries\CountryPack;
use App\Modules\Core\Models\Setting;

/**
 * Réglages des ventes, par organisation (table settings, clé « sales »).
 */
class SalesSettings
{
    public const KEY = 'sales';

    public static function defaults(): array
    {
        return [
            'quote_validity_days' => 30,
            'quote_reminder_days' => 7,
            'payment_terms_days' => 0,           // particuliers : payable à la réception
            'payment_terms_days_business' => 30, // professionnels
            'invoice_reminder_days' => [7, 21, 45],
            'quote_footer' => "Devis valable jusqu'à la date indiquée. Les prix des pièces peuvent varier selon la disponibilité.",
            'invoice_footer' => 'Merci pour votre confiance.',
            'accounts' => [], // surcharges par pays : ['BE' => ['customers' => '400000', ...]]
        ];
    }

    public static function all(): array
    {
        $stored = Setting::query()->whereNull('store_id')->where('key', self::KEY)->value('value') ?? [];

        return array_replace(self::defaults(), is_array($stored) ? $stored : []);
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    public static function save(array $values): void
    {
        $merged = array_replace(self::all(), array_intersect_key($values, self::defaults()));
        $setting = Setting::query()->whereNull('store_id')->where('key', self::KEY)->first() ?? new Setting(['key' => self::KEY]);
        $setting->value = $merged;
        $setting->save();
    }

    /** Comptes comptables d'un pays : défauts du pack pays + surcharges de l'organisation. */
    public static function accounts(CountryPack $country): array
    {
        $overrides = self::get('accounts')[$country->code()] ?? [];

        return array_replace($country->defaultAccounts(), array_filter(is_array($overrides) ? $overrides : []));
    }
}
