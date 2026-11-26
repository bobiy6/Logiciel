<?php

namespace App\Modules\Core\Countries;

/**
 * Pack Belgique. Règles à faire valider par un comptable belge avant la vente (phase 6).
 */
class Belgium implements CountryPack
{
    public function code(): string
    {
        return 'BE';
    }

    public function name(): string
    {
        return 'Belgique';
    }

    public function defaultLocale(): string
    {
        return 'fr_BE';
    }

    public function defaultTimezone(): string
    {
        return 'Europe/Brussels';
    }

    public function currency(): string
    {
        return 'EUR';
    }

    public function companyNumberLabel(): string
    {
        return "Numéro d'entreprise (BCE)";
    }

    /** Format officiel : 0123.456.789 */
    public function normalizeCompanyNumber(string $value): string
    {
        $digits = preg_replace('/\D/', '', preg_replace('/^BE/i', '', trim($value)));

        if (strlen($digits) === 9) {
            $digits = '0'.$digits; // anciens numéros à 9 chiffres
        }

        return strlen($digits) === 10
            ? substr($digits, 0, 4).'.'.substr($digits, 4, 3).'.'.substr($digits, 7, 3)
            : $digits;
    }

    /** 10 chiffres, commence par 0 ou 1, contrôle modulo 97. */
    public function isValidCompanyNumber(string $value): bool
    {
        $digits = preg_replace('/\D/', '', $this->normalizeCompanyNumber($value));

        if (! preg_match('/^[01]\d{9}$/', $digits)) {
            return false;
        }

        $base = (int) substr($digits, 0, 8);
        $check = (int) substr($digits, 8, 2);

        return 97 - ($base % 97) === $check;
    }

    public function normalizeVatNumber(string $value): string
    {
        $digits = preg_replace('/\D/', '', preg_replace('/^BE/i', '', trim($value)));

        if (strlen($digits) === 9) {
            $digits = '0'.$digits;
        }

        return 'BE'.$digits;
    }

    public function isValidVatNumber(string $value): bool
    {
        $normalized = $this->normalizeVatNumber($value);

        return preg_match('/^BE\d{10}$/', $normalized) === 1
            && $this->isValidCompanyNumber(substr($normalized, 2));
    }

    public function vatNumberFromCompanyNumber(string $companyNumber): ?string
    {
        return $this->isValidCompanyNumber($companyNumber)
            ? $this->normalizeVatNumber($companyNumber)
            : null;
    }

    public function defaultVatRates(): array
    {
        return [
            ['code' => 'standard', 'label' => 'Taux normal', 'rate' => '21.00'],
            ['code' => 'intermediate', 'label' => 'Taux intermédiaire', 'rate' => '12.00'],
            ['code' => 'reduced', 'label' => 'Taux réduit', 'rate' => '6.00'],
            ['code' => 'zero', 'label' => 'Taux zéro / exonéré', 'rate' => '0.00'],
        ];
    }

    public function storeLegalFields(): array
    {
        return [
            ['key' => 'rpm', 'label' => 'Registre des personnes morales (RPM, tribunal)', 'required' => false, 'rules' => ['nullable', 'string', 'max:120']],
            ['key' => 'establishment_number', 'label' => "Numéro d'unité d'établissement", 'required' => false, 'rules' => ['nullable', 'string', 'max:20']],
            ['key' => 'iban', 'label' => 'IBAN', 'required' => false, 'rules' => ['nullable', 'string', 'max:34']],
            ['key' => 'bic', 'label' => 'BIC', 'required' => false, 'rules' => ['nullable', 'string', 'max:11']],
        ];
    }

    public function rulesVersion(): string
    {
        return 'BE-2026.1';
    }
}
