/** Libellés lisibles des actions du journal d'audit. */
const subjects = {
    organizations: 'Organisation',
    stores: 'Magasin',
    users: 'Utilisateur',
    roles: 'Grade',
    customers: 'Client',
    tickets: 'Ticket',
    ticket_statuses: 'Statut',
    devices: 'Appareil',
    products: 'Article',
    repair_prices: 'Tarif de réparation',
    quotes: 'Devis',
    invoices: 'Facture',
    credit_notes: 'Note de crédit',
    payments: 'Paiement',
    suppliers: 'Fournisseur',
    purchase_orders: 'Commande fournisseur',
    buybacks: 'Rachat',
    ticket_parts: 'Pièce de ticket',
};

const events = {
    created: ['créé', 'emerald'],
    updated: ['modifié', 'sky'],
    deleted: ['supprimé', 'red'],
    restored: ['restauré', 'emerald'],
};

const specific = {
    'auth.login': ['Connexion', 'brand'],
    'auth.logout': ['Déconnexion', 'slate'],
    'auth.failed': ['Échec de connexion', 'amber'],
    'auth.password_reset': ['Mot de passe réinitialisé', 'amber'],
    'audit.exported': ['Journal exporté', 'slate'],
    'features.updated': ['Options modifiées', 'sky'],
    'organization.provisioned': ['Organisation créée', 'emerald'],
    'roles.created': ['Grade créé', 'emerald'],
    'roles.updated': ['Grade modifié', 'sky'],
    'roles.deleted': ['Grade supprimé', 'red'],
    'users.access_changed': ['Droits modifiés', 'amber'],
    'users.exported': ['Utilisateurs exportés', 'slate'],
    'users.invited': ['Invitation envoyée', 'brand'],
    'customers.exported': ['Clients exportés', 'slate'],
    'customers.imported': ['Clients importés', 'emerald'],
    'tickets.exported': ['Tickets exportés', 'slate'],
    'tickets.picked_up': ['Appareil restitué', 'emerald'],
    'tickets.unlock_code_viewed': ['Code de déverrouillage consulté', 'amber'],
    'workshop.settings_updated': ['Réglages atelier modifiés', 'sky'],
    'quotes.sent': ['Devis envoyé', 'brand'],
    'quotes.accepted': ['Devis accepté', 'emerald'],
    'quotes.refused': ['Devis refusé', 'red'],
    'invoices.issued': ['Facture émise', 'emerald'],
    'invoices.sent': ['Facture envoyée', 'brand'],
    'invoices.reminder_sent': ['Rappel de paiement envoyé', 'amber'],
    'credit_notes.issued': ['Note de crédit émise', 'amber'],
    'accounting.exported': ['Export comptable', 'slate'],
    'settings.sales_updated': ['Réglages des ventes modifiés', 'sky'],
    'settings.inventory_updated': ['Réglages du stock modifiés', 'sky'],
    'stock.adjusted': ['Stock corrigé', 'amber'],
    'stock.transferred': ['Stock transféré', 'sky'],
    'stock.exported': ['Stock exporté', 'slate'],
    'stock.imported': ['Stock importé', 'emerald'],
    'purchases.ordered': ['Commande envoyée au fournisseur', 'sky'],
    'purchases.cancelled': ['Commande fournisseur annulée', 'red'],
    'purchases.received': ['Livraison réceptionnée', 'emerald'],
    'buybacks.identity_viewed': ["Identité d'un vendeur consultée", 'amber'],
    'buybacks.exported': ['Registre des rachats exporté', 'slate'],
};

export function auditLabel(action) {
    if (specific[action]) return { label: specific[action][0], color: specific[action][1] };
    const [prefix, event] = action.split('.');
    if (subjects[prefix] && events[event]) {
        const word = events[event][0];
        const feminine = ['Organisation', 'Facture', 'Note de crédit'].includes(subjects[prefix]);
        return { label: `${subjects[prefix]} ${feminine ? word + 'e' : word}`, color: events[event][1] };
    }
    return { label: action, color: 'slate' };
}

/** Auteur affiché : les actions lancées en ligne de commande apparaissent comme « Système ». */
export const actorName = (name) => (!name || name === 'console' ? 'Système' : name);
