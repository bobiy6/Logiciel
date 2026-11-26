<?php

namespace App\Modules\Core\Countries;

/**
 * Pack France. Règles à faire valider par un comptable français avant la vente (phase 6).
 */
class France implements CountryPack
{
    public function code(): string
    {
        return 'FR';
    }

    public function name(): string
    {
        return 'France';
    }

    public function defaultLocale(): string
    {
        return 'fr_FR';
    }

    public function defaultTimezone(): string
    {
        return 'Europe/Paris';
    }

    public function currency(): string
    {
        return 'EUR';
    }

    public function companyNumberLabel(): string
    {
        return 'SIREN';
    }

    public function normalizeCompanyNumber(string $value): string
    {
        return preg_replace('/\D/', '', $value);
    }

    /** SIREN : 9 chiffres, clé de Luhn. */
    public function isValidCompanyNumber(string $value): bool
    {
        $digits = $this->normalizeCompanyNumber($value);

        return preg_match('/^\d{9}$/', $digits) === 1 && self::luhn($digits);
    }

    /** SIRET : 14 chiffres, clé de Luhn (exception historique de La Poste). */
    public static function isValidSiret(string $value): bool
    {
        $digits = preg_replace('/\D/', '', $value);

        if (preg_match('/^\d{14}$/', $digits) !== 1) {
            return false;
        }

        if (str_starts_with($digits, '356000000')) {
            return array_sum(str_split($digits)) % 5 === 0;
        }

        return self::luhn($digits);
    }

    public function normalizeVatNumber(string $value): string
    {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $value));

        return str_starts_with($clean, 'FR') ? $clean : 'FR'.$clean;
    }

    /** FR + clé (2 caractères) + SIREN ; clé numérique = (12 + 3 × (SIREN mod 97)) mod 97. */
    public function isValidVatNumber(string $value): bool
    {
        $normalized = $this->normalizeVatNumber($value);

        if (preg_match('/^FR([0-9A-HJ-NP-Z]{2})(\d{9})$/', $normalized, $m) !== 1) {
            return false;
        }

        if (! $this->isValidCompanyNumber($m[2])) {
            return false;
        }

        if (ctype_digit($m[1])) {
            return (int) $m[1] === $this->vatKey($m[2]);
        }

        return true; // clés alphanumériques (anciennes entités) : contrôle VIES en phase 2
    }

    public function vatNumberFromCompanyNumber(string $companyNumber): ?string
    {
        $siren = $this->normalizeCompanyNumber($companyNumber);

        if (! $this->isValidCompanyNumber($siren)) {
            return null;
        }

        return sprintf('FR%02d%s', $this->vatKey($siren), $siren);
    }

    public function defaultVatRates(): array
    {
        return [
            ['code' => 'standard', 'label' => 'Taux normal', 'rate' => '20.00'],
            ['code' => 'intermediate', 'label' => 'Taux intermédiaire', 'rate' => '10.00'],
            ['code' => 'reduced', 'label' => 'Taux réduit', 'rate' => '5.50'],
            ['code' => 'super_reduced', 'label' => 'Taux particulier', 'rate' => '2.10'],
            ['code' => 'zero', 'label' => 'Exonéré', 'rate' => '0.00'],
        ];
    }

    public function storeLegalFields(): array
    {
        return [
            ['key' => 'siret', 'label' => 'SIRET de l\'établissement', 'required' => true, 'rules' => ['required', 'string', 'regex:/^[\d ]{14,17}$/']],
            ['key' => 'ape', 'label' => 'Code APE / NAF', 'required' => false, 'rules' => ['nullable', 'string', 'regex:/^\d{2}\.?\d{2}[A-Z]$/i']],
            ['key' => 'rcs', 'label' => 'RCS / RM (ville d\'immatriculation)', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
            ['key' => 'share_capital', 'label' => 'Capital social', 'required' => false, 'rules' => ['nullable', 'string', 'max:40']],
            ['key' => 'iban', 'label' => 'IBAN', 'required' => false, 'rules' => ['nullable', 'string', 'max:34']],
            ['key' => 'bic', 'label' => 'BIC', 'required' => false, 'rules' => ['nullable', 'string', 'max:11']],
        ];
    }

    public function rulesVersion(): string
    {
        return 'FR-2026.1';
    }

    private function vatKey(string $siren): int
    {
        return (12 + 3 * ((int) $siren % 97)) % 97;
    }

    private static function luhn(string $digits): bool
    {
        $sum = 0;
        $alternate = false;

        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($alternate) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $alternate = ! $alternate;
        }

        return $sum % 10 === 0;
    }
}
