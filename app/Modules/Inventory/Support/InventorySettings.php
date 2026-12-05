<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Models\Setting;

/** Réglages du stock et des achats, par organisation (table settings, clé « inventory »). */
class InventorySettings
{
    public const KEY = 'inventory';

    public const LABEL_FORMATS = [
        '62x29' => 'Rouleau 62 × 29 mm (Brother QL, Dymo)',
        '57x32' => 'Rouleau 57 × 32 mm (Zebra, Dymo)',
        'a4_3x8' => 'Planche A4 de 24 étiquettes (70 × 37 mm)',
    ];

    public static function defaults(): array
    {
        return [
            'parts_received_status_id' => null, // statut appliqué au ticket quand toutes ses pièces sont arrivées
            'label_format' => '62x29',
            'label_show_price' => true,
            'buyback_terms' => "Je certifie être le propriétaire légitime de l'objet vendu, qu'il ne provient ni d'un vol ni d'un recel, et qu'il n'est grevé d'aucun crédit ou contrat en cours.",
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
}
