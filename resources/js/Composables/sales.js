export const quoteStatuses = {
    draft: { label: 'Brouillon', color: 'slate' },
    sent: { label: 'Envoyé', color: 'sky' },
    accepted: { label: 'Accepté', color: 'emerald' },
    refused: { label: 'Refusé', color: 'red' },
    expired: { label: 'Expiré', color: 'orange' },
    invoiced: { label: 'Facturé', color: 'violet' },
};

export const paymentStatuses = {
    unpaid: { label: 'Non payée', color: 'amber' },
    partial: { label: 'Partiellement payée', color: 'orange' },
    paid: { label: 'Payée', color: 'emerald' },
};

/** Statut affiché d'une facture ou d'une note de crédit. */
export function invoiceBadge(i) {
    if (i.status === 'draft') return { label: 'Brouillon', color: 'slate' };
    if (i.type === 'credit_note') return Number(i.balance) > 0 ? { label: 'À rembourser', color: 'orange' } : { label: 'Soldée', color: 'violet' };
    if (i.is_overdue) return { label: 'En retard', color: 'red' };
    return paymentStatuses[i.payment_status] ?? paymentStatuses.unpaid;
}

export const docKinds = { quote: 'Devis', invoice: 'Facture', credit_note: 'Note de crédit' };

export const priceModes = { gross: 'Prix TVA comprise (particuliers)', net: 'Prix hors TVA (professionnels)' };

export const methodIcons = { cash: 'Espèces', card: 'Carte', transfer: 'Virement', check: 'Chèque', other: 'Autre' };

/** Calcul indicatif côté écran (le serveur refait le calcul exact à l'enregistrement). */
export function previewTotals(lines, priceMode, rates, chargesVat = true) {
    const groups = {};
    let sum = 0;
    for (const l of lines) {
        const total = Math.round((Number(l.quantity) || 0) * (Number(l.unit_price) || 0) * (100 - (Number(l.discount_percent) || 0))) / 100;
        const rate = chargesVat ? Number(rates[l.vat_code]?.rate ?? 0) : 0;
        groups[rate] = (groups[rate] ?? 0) + total;
        sum += total;
    }
    let net = 0;
    let vat = 0;
    for (const [rate, total] of Object.entries(groups)) {
        const r = Number(rate) / 100;
        if (priceMode === 'gross') {
            const n = Math.round((total / (1 + r)) * 100) / 100;
            net += n;
            vat += total - n;
        } else {
            const v = Math.round(total * r * 100) / 100;
            net += total;
            vat += v;
        }
    }
    return { net, vat, gross: net + vat, sum };
}
