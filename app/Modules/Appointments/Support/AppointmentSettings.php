<?php

namespace App\Modules\Appointments\Support;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\Store;
use Illuminate\Support\Str;

/** Réglages des rendez-vous, par magasin (clé « appointments », store_id renseigné). */
class AppointmentSettings
{
    public const KEY = 'appointments';

    public const DAYS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'public_key' => null,
            'slot_minutes' => 30,
            'capacity' => 1,
            'min_notice_hours' => 2,
            'max_days_ahead' => 30,
            // Plages d'ouverture par jour ISO (1 = lundi) : [["09:30", "12:30"], ["13:30", "18:00"]]
            'hours' => [
                1 => [['09:30', '12:30'], ['13:30', '18:00']], 2 => [['09:30', '12:30'], ['13:30', '18:00']],
                3 => [['09:30', '12:30'], ['13:30', '18:00']], 4 => [['09:30', '12:30'], ['13:30', '18:00']],
                5 => [['09:30', '12:30'], ['13:30', '18:00']], 6 => [['10:00', '17:00']], 7 => [],
            ],
            'reasons' => ['Diagnostic / devis', 'Dépôt d\'un appareil', 'Retrait d\'un appareil', 'Conseil ou achat', 'Récupération de données'],
            'intro' => 'Choisissez un créneau : nous vous accueillons sans attente.',
        ];
    }

    public static function for(Store $store): array
    {
        $setting = self::model($store);
        $values = array_replace(self::defaults(), is_array($setting?->value) ? $setting->value : []);
        if (! $values['public_key']) {
            $values['public_key'] = Str::random(24);
            self::save($store, ['public_key' => $values['public_key']]);
        }

        return $values;
    }

    public static function save(Store $store, array $values): void
    {
        $setting = self::model($store) ?? new Setting(['key' => self::KEY, 'store_id' => $store->id]);
        $current = is_array($setting->value) ? $setting->value : [];
        $setting->value = array_replace(self::defaults(), $current, array_intersect_key($values, self::defaults()));
        $setting->save();
    }

    private static function model(Store $store): ?Setting
    {
        return Setting::query()->where('store_id', $store->id)->where('key', self::KEY)->first();
    }
}
