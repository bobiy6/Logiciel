<?php

namespace App\Modules\Core\Permissions;

/**
 * Catalogue de tous les droits fins de l'application, par module.
 *
 * Nom d'un droit : "<module>.<action>" (ex. "users.create"). Les modules des phases
 * suivantes sont déclarés dès maintenant pour que les grades puissent être préparés ;
 * leurs écrans arriveront avec la phase correspondante.
 *
 * Après modification : php artisan permissions:sync
 */
class PermissionRegistry
{
    public const ACTION_LABELS = [
        'view' => 'Voir',
        'create' => 'Créer',
        'update' => 'Modifier',
        'delete' => 'Supprimer',
        'export' => 'Exporter',
    ];

    /**
     * @return array<string, array{label: string, group: string, actions: array<string, string>}>
     */
    public static function modules(): array
    {
        $crud = ['view', 'create', 'update', 'delete'];
        $crudx = [...$crud, 'export'];

        return [
            // Noyau (phase 1)
            'organization' => self::module('Organisation', 'Administration', ['view', 'update']),
            'stores' => self::module('Magasins', 'Administration', $crud),
            'users' => self::module('Utilisateurs', 'Administration', $crudx),
            'roles' => self::module('Grades et permissions', 'Administration', $crud),
            'features' => self::module('Options activables', 'Administration', ['view', 'update']),
            'settings' => self::module('Paramètres', 'Administration', ['view', 'update']),
            'audit' => self::module("Journal d'audit", 'Administration', ['view', 'export']),

            // Atelier (phase 2)
            'customers' => self::module('Clients', 'Atelier', $crudx),
            'devices' => self::module('Appareils', 'Atelier', $crud, ['view_secret' => "Voir le mot de passe de l'appareil"]),
            'tickets' => self::module('Tickets de réparation', 'Atelier', $crudx, [
                'assign' => 'Assigner un technicien',
                'change_status' => 'Changer le statut',
                'internal_notes' => 'Notes internes',
            ]),
            'ticket_statuses' => self::module('Statuts de tickets', 'Atelier', $crud),
            'email_templates' => self::module("Modèles d'e-mails", 'Atelier', ['view', 'update']),

            // Ventes (phase 3)
            'products' => self::module('Catalogue', 'Ventes', $crudx, ['view_cost' => "Voir les prix d'achat"]),
            'quotes' => self::module('Devis', 'Ventes', $crudx),
            'invoices' => self::module('Factures', 'Ventes', ['view', 'create', 'export'], [
                'issue' => 'Émettre (figer) une facture',
                'cancel' => 'Annuler via note de crédit',
            ]),
            'credit_notes' => self::module('Notes de crédit', 'Ventes', ['view', 'create', 'export']),
            'payments' => self::module('Paiements', 'Ventes', ['view', 'create', 'delete', 'export']),
            'accounting' => self::module('Exports comptables et TVA', 'Ventes', ['view', 'export']),

            // Stock et achats (phase 4)
            'stock' => self::module('Stock', 'Stock et achats', ['view', 'update', 'export'], ['adjust' => 'Corriger un stock']),
            'suppliers' => self::module('Fournisseurs', 'Stock et achats', $crud),
            'purchases' => self::module('Commandes fournisseurs', 'Stock et achats', $crudx, ['receive' => 'Réceptionner']),
            'buybacks' => self::module("Rachats d'occasion", 'Stock et achats', ['view', 'create', 'export'], [
                'view_identity' => "Voir la pièce d'identité du vendeur",
            ]),

            // Points, contrats, caisse (phase 5)
            'points' => self::module('Points', 'Fidélité et contrats', ['view', 'export'], ['adjust' => 'Ajouter / retirer des points']),
            'contracts' => self::module('Contrats', 'Fidélité et contrats', $crudx),
            'pos' => self::module('Caisse', 'Caisse', ['view', 'create', 'export'], [
                'open' => 'Ouvrir une caisse',
                'close' => 'Clôturer une caisse',
                'cash_movement' => 'Entrées / sorties d\'espèces',
                'manage' => 'Gérer les caisses (création, réglages)',
            ]),
            'messages' => self::module('SMS et WhatsApp', 'Relation client', ['view'], ['send' => 'Envoyer un SMS / WhatsApp']),
            'appointments' => self::module('Rendez-vous', 'Relation client', $crud),

            // Rapports (phase 6)
            'reports' => self::module('Tableau de bord et rapports', 'Rapports', ['view', 'export'], ['financial' => 'Rapports financiers']),
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        $names = [];
        foreach (self::modules() as $module => $def) {
            foreach (array_keys($def['actions']) as $action) {
                $names[] = "{$module}.{$action}";
            }
        }

        return $names;
    }

    public static function exists(string $permission): bool
    {
        return in_array($permission, self::all(), true);
    }

    /**
     * @param  list<string>  $actions
     * @param  array<string, string>  $extra
     */
    private static function module(string $label, string $group, array $actions, array $extra = []): array
    {
        $resolved = [];
        foreach ($actions as $action) {
            $resolved[$action] = self::ACTION_LABELS[$action];
        }

        return ['label' => $label, 'group' => $group, 'actions' => $resolved + $extra];
    }
}
