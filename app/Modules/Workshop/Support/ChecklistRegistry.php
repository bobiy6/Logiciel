<?php

namespace App\Modules\Workshop\Support;

/**
 * Points de contrôle proposés au dépôt, selon le type d'appareil.
 * Chaque point est noté : ok, ko (défaut constaté) ou na (non vérifiable).
 */
class ChecklistRegistry
{
    public const STATES = ['ok' => 'OK', 'ko' => 'Défaut', 'na' => 'Non vérifié'];

    public static function forType(string $type): array
    {
        $screen = ['Écran (fissures, pixels morts)', 'Coque / châssis (rayures, chocs)'];

        return match ($type) {
            'smartphone', 'tablet' => [...$screen, 'Vitre arrière', 'Boutons (volume, marche)', 'Caméras', 'Haut-parleur / micro',
                'Connecteur de charge', 'Batterie (gonflement)', 'Face ID / Touch ID', 'Traces d\'oxydation / liquide', 'Carte SIM retirée'],
            'laptop' => [...$screen, 'Clavier', 'Pavé tactile', 'Charnières', 'Ports USB / HDMI', 'Batterie (gonflement)',
                'Chargeur fourni', 'Webcam', 'Traces de liquide'],
            'desktop' => ['Boîtier (chocs)', 'Démarrage', 'Ports USB', 'Câble d\'alimentation fourni', 'Bruit anormal / ventilateurs'],
            'console' => ['Coque (rayures, chocs)', 'Ports HDMI / USB', 'Lecteur de disque', 'Manettes fournies', 'Ventilation / bruit'],
            'watch' => ['Écran', 'Bracelet', 'Boutons / couronne', 'Capteurs arrière', 'Chargeur fourni'],
            default => ['État général', 'Démarrage', 'Accessoires fournis'],
        };
    }

    /** Liste prête à remplir : [{label, state, note}]. */
    public static function blank(string $type): array
    {
        return array_map(fn ($label) => ['label' => $label, 'state' => 'na', 'note' => null], self::forType($type));
    }
}
