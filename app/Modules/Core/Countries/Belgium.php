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

    public function paymentMethods(): array
    {
        return ['cash' => 'Espèces', 'card' => 'Carte (Bancontact, crédit)', 'transfer' => 'Virement', 'other' => 'Autre'];
    }

    /** Loi du 11 janvier 1993 (art. 67) : paiement en espèces limité à 3 000 €. */
    public function cashPaymentLimit(): ?string
    {
        return '3000.00';
    }

    public function invoiceMentions(bool $businessCustomer): array
    {
        return $businessCustomer
            ? ['En cas de retard de paiement, des intérêts de retard au taux légal et une indemnité forfaitaire pourront être réclamés conformément à la loi du 2 août 2002 concernant la lutte contre le retard de paiement dans les transactions commerciales.']
            : [];
    }

    public function marginSchemeMention(): string
    {
        return "Régime particulier de taxation de la marge bénéficiaire — biens d'occasion (art. 58, § 4, du Code de la TVA). TVA non déductible.";
    }

    public function buybackRegisterName(): string
    {
        return "Registre des achats de biens d'occasion";
    }

    public function identityDocumentTypes(): array
    {
        return ['id_card' => "Carte d'identité (eID)", 'residence_permit' => 'Titre de séjour', 'passport' => 'Passeport', 'driving_license' => 'Permis de conduire'];
    }

    public function vatRegimeMention(string $regime): ?string
    {
        return match ($regime) {
            'franchise' => 'Petite entreprise soumise au régime de la franchise de taxe. TVA non applicable (art. 56bis du Code de la TVA).',
            'intra_eu' => 'Autoliquidation : TVA due par le cocontractant (art. 21, § 2 et art. 39bis du Code de la TVA ; art. 138 et 196 de la directive 2006/112/CE).',
            'export' => 'Exemption de TVA : exportation hors de l\'Union européenne (art. 39 du Code de la TVA).',
            default => null,
        };
    }

    /** Communication structurée belge : +++123/4567/89012+++ (10 chiffres + modulo 97). */
    public function paymentReference(string $documentNumber, int $year, int $sequence, int $storeId): string
    {
        $base = sprintf('%03d%02d%05d', $storeId % 1000, $year % 100, $sequence % 100000);
        $check = (int) $base % 97;
        $check = $check === 0 ? 97 : $check;
        $digits = $base.sprintf('%02d', $check);

        return '+++'.substr($digits, 0, 3).'/'.substr($digits, 3, 4).'/'.substr($digits, 7, 5).'+++';
    }

    /** Plan comptable minimum normalisé (PCMN). */
    public function defaultAccounts(): array
    {
        return [
            'customers' => '400000', 'sales_services' => '700000', 'sales_goods' => '700100', 'vat_collected' => '451000',
            'bank' => '550000', 'cash' => '570000', 'card' => '580000', 'other' => '499000',
            'journal_sales' => 'VEN', 'journal_bank' => 'FIN',
        ];
    }

    public function rulesVersion(): string
    {
        return 'BE-2026.2';
    }

    public function phonePrefix(): string
    {
        return '32';
    }

    public function posReceiptMentions(): array
    {
        return ['Ticket de caisse — ne tient pas lieu de facture. Facture sur demande.'];
    }
}
