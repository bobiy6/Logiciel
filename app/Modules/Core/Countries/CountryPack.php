<?php

namespace App\Modules\Core\Countries;

/**
 * « Pack pays » : toutes les règles propres à un pays. Le noyau n'appelle que cette
 * interface — jamais de règle de pays en dur. Ajouter un pays = ajouter une classe
 * et l'enregistrer dans config/countries.php.
 *
 * Phase 1 : identité, formats des identifiants, taux de TVA par défaut.
 * Phase 6 : mentions légales, facturation électronique, exports comptables, caisse.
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
}
