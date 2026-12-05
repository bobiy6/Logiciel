<?php

namespace App\Modules\Core\Features;

/**
 * Options activables / désactivables par le manager (par organisation).
 */
class FeatureRegistry
{
    /**
     * @return array<string, array{label: string, description: string, default: bool}>
     */
    public static function all(): array
    {
        return [
            'portal' => ['label' => 'Portail client', 'description' => 'Espace en ligne où le client suit ses réparations.', 'default' => true],
            'quotes' => ['label' => 'Devis', 'description' => 'Création de devis et validation en ligne.', 'default' => true],
            'stock' => ['label' => 'Gestion de stock', 'description' => 'Pièces, mouvements, alertes de stock bas.', 'default' => true],
            'purchases' => ['label' => 'Commandes fournisseurs', 'description' => 'Fournisseurs, commandes, réceptions.', 'default' => true],
            'buybacks' => ['label' => "Rachat d'occasion", 'description' => "Rachat d'appareils aux particuliers, registre de police, revente sous le régime de la marge.", 'default' => true],
            'points' => ['label' => 'Système de points', 'description' => 'Soldes de points, packs, paiement en points.', 'default' => false],
            'contracts' => ['label' => 'Contrats', 'description' => 'Contrats de maintenance et d\'assistance.', 'default' => false],
            'pos' => ['label' => 'Caisse', 'description' => 'Ventes au comptoir, ouverture et clôture de caisse.', 'default' => true],
            'payment_cash' => ['label' => 'Paiement en espèces', 'description' => 'Autoriser le paiement en espèces.', 'default' => true],
            'payment_card' => ['label' => 'Paiement par carte', 'description' => 'Autoriser le paiement par carte.', 'default' => true],
            'payment_transfer' => ['label' => 'Paiement par virement', 'description' => 'Autoriser le paiement par virement.', 'default' => true],
            'sms' => ['label' => 'SMS et WhatsApp', 'description' => 'Messages « appareil prêt » et changements de statut par SMS ou WhatsApp (fournisseur à configurer).', 'default' => false],
            'reviews' => ['label' => 'Demandes d\'avis Google', 'description' => 'Après le retrait, invitation à laisser un avis (clients ayant accepté d\'être contactés).', 'default' => false],
            'appointments' => ['label' => 'Rendez-vous en ligne', 'description' => 'Prise de rendez-vous depuis le portail ou le site du magasin, confirmation et rappel.', 'default' => false],
        ];
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::all());
    }
}
