<?php

namespace App\Modules\Core\Countries;

/**
 * « Pack pays » : toutes les règles propres à un pays. Le noyau n'appelle que cette
 * interface — jamais de règle de pays en dur. Ajouter un pays = ajouter une classe
 * et l'enregistrer dans config/countries.php.
 *
 * Phase 1 : identité, formats des identifiants, taux de TVA par défaut.
 * Phase 3 : mentions légales des factures, moyens de paiement, comptes comptables.
 * Phase 6 : facturation électronique, caisse (à faire valider par un comptable).
 */
interface CountryPack
{
    /** Code ISO 3166-1 alpha-2 (BE, FR...). */
    public function code(): string;

    public function name(): string;

    public function defaultLocale(): string;

    public function defaultTimezone(): string;

    public function currency(): string;

    /** Libellé du numéro d'entreprise (« Numéro d'entreprise (BCE) », « SIREN »). */
    public function companyNumberLabel(): string;

    public function normalizeCompanyNumber(string $value): string;

    public function isValidCompanyNumber(string $value): bool;

    public function normalizeVatNumber(string $value): string;

    public function isValidVatNumber(string $value): bool;

    /** Numéro de TVA déduit du numéro d'entreprise, si le pays le permet. */
    public function vatNumberFromCompanyNumber(string $companyNumber): ?string;

    /**
     * Taux de TVA par défaut proposés à la création d'un magasin.
     *
     * @return list<array{code: string, label: string, rate: string}>
     */
    public function defaultVatRates(): array;

    /**
     * Champs légaux supplémentaires propres au pays pour la fiche magasin.
     *
     * @return list<array{key: string, label: string, required: bool, rules: list<string>}>
     */
    public function storeLegalFields(): array;

    /** Version des règles, pour tracer les documents émis avec un jeu de règles donné. */
    public function rulesVersion(): string;

    /**
     * Moyens de paiement proposés (clé => libellé). Les clés cash, card et transfer
     * peuvent être désactivées par les options de l'organisation.
     *
     * @return array<string, string>
     */
    public function paymentMethods(): array;

    /** Plafond légal d'un paiement en espèces à un professionnel, en euros (null = aucun). */
    public function cashPaymentLimit(): ?string;

    /**
     * Mentions légales à imprimer sur une facture.
     *
     * @return list<string>
     */
    public function invoiceMentions(bool $businessCustomer): array;

    /** Mention obligatoire selon le régime de TVA (franchise, autoliquidation, export). */
    public function vatRegimeMention(string $regime): ?string;

    /** Mention obligatoire quand la facture contient des biens d'occasion vendus sous le régime de la marge. */
    public function marginSchemeMention(): string;

    /** Nom du registre légal des rachats d'objets d'occasion. */
    public function buybackRegisterName(): string;

    /** @return array<string, string> pièces d'identité acceptées pour un rachat */
    public function identityDocumentTypes(): array;

    /** Référence de paiement à indiquer sur un virement (ex. communication structurée belge). */
    public function paymentReference(string $documentNumber, int $year, int $sequence, int $storeId): string;

    /**
     * Comptes du plan comptable proposés par défaut pour les exports.
     *
     * @return array{customers: string, sales_services: string, sales_goods: string, vat_collected: string, bank: string, cash: string, card: string, other: string, journal_sales: string, journal_bank: string}
     */
    public function defaultAccounts(): array;

    /** Indicatif téléphonique international (sans « + »), pour envoyer des SMS au format E.164. */
    public function phonePrefix(): string;

    /** @return list<string> mentions imprimées en bas des tickets de caisse */
    public function posReceiptMentions(): array;
}
