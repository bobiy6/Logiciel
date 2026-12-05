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

    public function paymentMethods(): array
    {
        return ['cash' => 'Espèces', 'card' => 'Carte bancaire', 'transfer' => 'Virement', 'check' => 'Chèque', 'other' => 'Autre'];
    }

    /** Article L112-6 du Code monétaire et financier : 1 000 € pour un client résidant en France. */
    public function cashPaymentLimit(): ?string
    {
        return '1000.00';
    }

    public function invoiceMentions(bool $businessCustomer): array
    {
        return $businessCustomer
            ? [
                'En cas de retard de paiement, une pénalité égale à trois fois le taux d\'intérêt légal sera exigible (article L441-10 du Code de commerce).',
                'Indemnité forfaitaire pour frais de recouvrement en cas de retard de paiement : 40 € (article D441-5 du Code de commerce).',
                'Pas d\'escompte pour paiement anticipé.',
            ]
            : [];
    }

    public function marginSchemeMention(): string
    {
        return "Régime particulier – Biens d'occasion (art. 297 A du CGI). TVA non récupérable.";
    }

    public function buybackRegisterName(): string
    {
        return 'Livre de police (registre des objets mobiliers)';
    }

    public function identityDocumentTypes(): array
    {
        return ['id_card' => "Carte nationale d'identité", 'residence_permit' => 'Titre de séjour', 'passport' => 'Passeport', 'driving_license' => 'Permis de conduire'];
    }

    public function vatRegimeMention(string $regime): ?string
    {
        return match ($regime) {
            'franchise' => 'TVA non applicable, art. 293 B du CGI.',
            'intra_eu' => 'Autoliquidation. Exonération de TVA, article 262 ter I du CGI (livraisons) / article 283-2 du CGI (prestations).',
            'export' => 'Exonération de TVA, article 262 I du CGI (exportation).',
            default => null,
        };
    }

    public function paymentReference(string $documentNumber, int $year, int $sequence, int $storeId): string
    {
        return $documentNumber;
    }

    /** Plan comptable général (PCG). */
    public function defaultAccounts(): array
    {
        return [
            'customers' => '411000', 'sales_services' => '706000', 'sales_goods' => '707000', 'vat_collected' => '445710',
            'bank' => '512000', 'cash' => '530000', 'card' => '511200', 'other' => '471000',
            'journal_sales' => 'VE', 'journal_bank' => 'BQ',
        ];
    }

    public function rulesVersion(): string
    {
        return 'FR-2026.2';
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

    public function phonePrefix(): string
    {
        return '33';
    }

    public function posReceiptMentions(): array
    {
        return ['Ticket de caisse — facture sur demande (obligatoire pour un client professionnel).', 'Conservez ce ticket : il vous sera demandé pour tout échange ou retour.'];
    }
}
