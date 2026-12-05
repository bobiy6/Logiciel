<?php

namespace App\Modules\Loyalty\Support;

use App\Modules\Core\Models\Setting;

/** Réglages des points, par organisation (clé « points »). */
class PointsSettings
{
    public const KEY = 'points';

    public static function defaults(): array
    {
        return [
            'point_value' => '1.00',   // valeur d'un point en euros
            'expiry_months' => null,   // null = pas d'expiration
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
        $setting = Setting::query()->whereNull('store_id')->where('key', self::KEY)->first() ?? new Setting(['key' => self::KEY]);
        $setting->value = array_replace(self::all(), array_intersect_key($values, self::defaults()));
        $setting->save();
    }

    public static function value(): float
    {
        return max(0.01, (float) self::get('point_value'));
    }
}
