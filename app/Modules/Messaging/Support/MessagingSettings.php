<?php

namespace App\Modules\Messaging\Support;

use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\Crypt;

/**
 * Réglages SMS / WhatsApp et avis (par organisation, clé « messaging »).
 * Le jeton du fournisseur est chiffré en base (APP_KEY) et n'est jamais renvoyé à l'écran.
 */
class MessagingSettings
{
    public const KEY = 'messaging';

    public const PROVIDERS = ['log' => 'Journal uniquement (test, aucun envoi réel)', 'twilio' => 'Twilio (SMS et WhatsApp)'];

    public static function defaults(): array
    {
        return [
            'provider' => 'log',
            'account_sid' => null,
            'auth_token' => null,       // chiffré
            'sms_from' => null,         // numéro ou nom d'expéditeur (11 caractères max.)
            'whatsapp_from' => null,    // numéro WhatsApp Business (E.164)
            'channel' => 'sms',         // canal préféré : sms ou whatsapp
            'review_delay_hours' => 3,
            'review_interval_days' => 180,
            'review_message' => 'Bonjour {prenom}, merci pour votre confiance ! Votre avis compte beaucoup pour nous : {lien} — {magasin}',
            'review_urls' => [],        // [store_id => url Google]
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
        if (array_key_exists('auth_token', $values)) {
            $values['auth_token'] = filled($values['auth_token']) ? Crypt::encryptString($values['auth_token']) : self::get('auth_token');
        }
        $setting = Setting::query()->whereNull('store_id')->where('key', self::KEY)->first() ?? new Setting(['key' => self::KEY]);
        $setting->value = array_replace(self::all(), array_intersect_key($values, self::defaults()));
        $setting->save();
    }

    public static function token(): ?string
    {
        $encrypted = self::get('auth_token');

        return $encrypted ? Crypt::decryptString($encrypted) : null;
    }

    /** Réglages affichables (sans secret). */
    public static function public(): array
    {
        $all = self::all();
        $all['has_token'] = filled($all['auth_token']);
        unset($all['auth_token']);

        return $all;
    }

    public static function reviewUrl(int $storeId): ?string
    {
        return self::get('review_urls')[$storeId] ?? self::get('review_urls')[(string) $storeId] ?? null;
    }
}
