/** Libellés lisibles des actions du journal d'audit. */
const subjects = {
    organizations: 'Organisation',
    stores: 'Magasin',
    users: 'Utilisateur',
    roles: 'Grade',
    customers: 'Client',
    tickets: 'Ticket',
    ticket_statuses: 'Statut',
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
};

export function auditLabel(action) {
    if (specific[action]) return { label: specific[action][0], color: specific[action][1] };
    const [prefix, event] = action.split('.');
    if (subjects[prefix] && events[event]) {
        const word = events[event][0];
        const feminine = ['Organisation'].includes(subjects[prefix]);
        return { label: `${subjects[prefix]} ${feminine ? word + 'e' : word}`, color: events[event][1] };
    }
    return { label: action, color: 'slate' };
}

/** Auteur affiché : les actions lancées en ligne de commande apparaissent comme « Système ». */
export const actorName = (name) => (!name || name === 'console' ? 'Système' : name);
