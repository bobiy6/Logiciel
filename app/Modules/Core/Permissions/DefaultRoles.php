<?php

namespace App\Modules\Core\Permissions;

/**
 * Grades créés pour chaque nouvelle organisation. Le manager peut ensuite les
 * ajuster et créer ses propres grades. Le grade « manager » est protégé :
 * il a toujours tous les droits et ne peut être ni supprimé ni restreint.
 */
class DefaultRoles
{
    public const MANAGER = 'manager';

    /**
     * @return array<string, array{label: string, description: string, permissions: list<string>|'*'}>
     */
    public static function definitions(): array
    {
        return [
            self::MANAGER => [
                'label' => 'Manager',
                'description' => 'Accès complet au logiciel, y compris les paramètres et les utilisateurs.',
                'permissions' => '*',
            ],
            'accounting' => [
                'label' => 'Comptabilité',
                'description' => 'Factures, avoirs, paiements, exports comptables, rapports financiers et TVA.',
                'permissions' => [
                    'customers.view', 'customers.export',
                    'quotes.view', 'quotes.export',
                    'invoices.view', 'invoices.create', 'invoices.issue', 'invoices.cancel', 'invoices.export',
                    'credit_notes.view', 'credit_notes.create', 'credit_notes.export',
                    'payments.view', 'payments.create', 'payments.export',
                    'accounting.view', 'accounting.export',
                    'contracts.view', 'contracts.export', 'points.view', 'points.export', 'pos.view', 'pos.export',
                    'products.view', 'products.view_cost', 'stock.view', 'stock.export', 'purchases.view', 'purchases.export', 'buybacks.view', 'buybacks.export',
                    'reports.view', 'reports.export', 'reports.financial',
                ],
            ],
            'technician' => [
                'label' => 'Technicien',
                'description' => 'Tickets, diagnostic, pièces utilisées, temps passé, notes internes.',
                'permissions' => [
                    'customers.view',
                    'devices.view', 'devices.create', 'devices.update', 'devices.view_secret',
                    'tickets.view', 'tickets.create', 'tickets.update', 'tickets.change_status', 'tickets.internal_notes',
                    'products.view', 'stock.view', 'purchases.view', 'purchases.receive', 'suppliers.view',
                    'contracts.view', 'appointments.view', 'messages.view', 'messages.send',
                ],
            ],
            'sales' => [
                'label' => 'Vendeur / accueil',
                'description' => 'Clients, devis, ventes en caisse, encaissements.',
                'permissions' => [
                    'customers.view', 'customers.create', 'customers.update',
                    'devices.view', 'devices.create', 'devices.update',
                    'tickets.view', 'tickets.create', 'tickets.update', 'tickets.change_status', 'tickets.internal_notes',
                    'quotes.view', 'quotes.create', 'quotes.update',
                    'invoices.view', 'invoices.create', 'invoices.issue',
                    'payments.view', 'payments.create',
                    'products.view', 'stock.view', 'purchases.view', 'purchases.receive', 'suppliers.view',
                    'buybacks.view', 'buybacks.create', 'buybacks.view_identity',
                    'points.view', 'contracts.view', 'contracts.create', 'contracts.update',
                    'pos.view', 'pos.create', 'pos.open', 'pos.close', 'pos.cash_movement',
                    'messages.view', 'messages.send',
                    'appointments.view', 'appointments.create', 'appointments.update', 'appointments.delete',
                ],
            ],
        ];
    }
}
