// Aides d'affichage du module Stock et achats.

/** Quantité sans décimales inutiles (3 → « 3 », 2.5 → « 2,5 »). */
export function qty(value) {
    if (value === null || value === undefined || value === '') return '—';
    return new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 3 }).format(Number(value));
}

export const partStatuses = {
    awaiting: ['orange', 'À commander'],
    ordered: ['sky', 'Commandée'],
    reserved: ['violet', 'Réservée'],
    consumed: ['emerald', 'Utilisée'],
    released: ['slate', 'Libérée'],
};

export const orderStatuses = {
    draft: ['slate', 'Brouillon'],
    ordered: ['sky', 'Commandée'],
    partial: ['amber', 'Reçue en partie'],
    received: ['emerald', 'Reçue'],
    cancelled: ['red', 'Annulée'],
};

export const buybackStatuses = {
    in_stock: ['sky', 'En stock'],
    sold: ['emerald', 'Vendu'],
};

export const movementColors = {
    receipt: 'emerald', initial: 'sky', buyback: 'violet', return: 'emerald', transfer_in: 'sky',
    sale: 'brand', ticket_use: 'orange', adjustment: 'amber', transfer_out: 'slate',
};
