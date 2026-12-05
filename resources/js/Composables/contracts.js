export const contractStatusColors = { active: 'emerald', expired: 'slate', renewed: 'sky', cancelled: 'red' };

/** Minutes → « 3 h 30 » ; null → « illimité ». */
export function hours(minutes) {
    if (minutes === null || minutes === undefined) return 'illimité';
    const neg = minutes < 0;
    const m = Math.abs(minutes);
    const h = Math.floor(m / 60);
    const r = m % 60;
    return `${neg ? '-' : ''}${h} h${r ? String(r).padStart(2, '0') : ''}`;
}
