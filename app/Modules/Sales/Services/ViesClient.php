<?php

namespace App\Modules\Sales\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Vérification d'un numéro de TVA européen auprès du service VIES de la Commission européenne.
 */
class ViesClient
{
    public const URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/%s/vat/%s';

    /**
     * @return array{valid: bool, name: ?string, address: ?string}|null null si le service ne répond pas
     */
    public function check(string $vatNumber): ?array
    {
        $vat = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $vatNumber));
        if (! preg_match('/^([A-Z]{2})([A-Z0-9]{2,13})$/', $vat, $m)) {
            return ['valid' => false, 'name' => null, 'address' => null];
        }

        try {
            $response = Http::timeout(8)->acceptJson()->get(sprintf(self::URL, $m[1], $m[2]));
            if (! $response->successful() || $response->json('isValid') === null) {
                return null;
            }

            $clean = fn ($v) => in_array(trim((string) $v), ['', '---'], true) ? null : trim(preg_replace('/\s+/', ' ', (string) $v));

            return ['valid' => (bool) $response->json('isValid'), 'name' => $clean($response->json('name')), 'address' => $clean($response->json('address'))];
        } catch (Throwable) {
            return null;
        }
    }
}
