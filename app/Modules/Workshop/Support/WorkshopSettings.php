<?php

namespace App\Modules\Workshop\Support;

use App\Modules\Core\Models\Setting;

/**
 * Réglages de l'atelier, par organisation (table settings, clé « workshop »).
 */
class WorkshopSettings
{
    public const KEY = 'workshop';

    public static function defaults(): array
    {
        return [
            'warranty_days' => 90,
            'reminder_days' => [30, 60, 90],
            'abandon_days' => 180,
            'intake_terms' => "Le client confirme l'état de l'appareil décrit ci-dessus et accepte les conditions générales de réparation.\n"
                ."Le magasin n'est pas responsable des données : pensez à les sauvegarder avant le dépôt.\n"
                ."Un appareil non récupéré dans les délais indiqués après l'avis de mise à disposition pourra être considéré comme abandonné, conformément aux conditions générales.",
            'default_due_days' => 5,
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
