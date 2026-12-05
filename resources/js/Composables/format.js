export const statusColors = {
    slate: { pill: 'bg-slate-100 text-slate-700 ring-slate-500/20', dot: 'bg-slate-400', bar: 'bg-slate-400' },
    sky: { pill: 'bg-sky-50 text-sky-700 ring-sky-600/20', dot: 'bg-sky-500', bar: 'bg-sky-500' },
    indigo: { pill: 'bg-indigo-50 text-indigo-700 ring-indigo-600/20', dot: 'bg-indigo-500', bar: 'bg-indigo-500' },
    violet: { pill: 'bg-violet-50 text-violet-700 ring-violet-600/20', dot: 'bg-violet-500', bar: 'bg-violet-500' },
    amber: { pill: 'bg-amber-50 text-amber-800 ring-amber-600/20', dot: 'bg-amber-500', bar: 'bg-amber-500' },
    orange: { pill: 'bg-orange-50 text-orange-700 ring-orange-600/20', dot: 'bg-orange-500', bar: 'bg-orange-500' },
    emerald: { pill: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20', dot: 'bg-emerald-500', bar: 'bg-emerald-500' },
    red: { pill: 'bg-red-50 text-red-700 ring-red-600/20', dot: 'bg-red-500', bar: 'bg-red-500' },
};

export const colorOf = (c) => statusColors[c] ?? statusColors.slate;

export function money(value) {
    if (value === null || value === undefined || value === '') return '—';
    return new Intl.NumberFormat('fr-BE', { style: 'currency', currency: 'EUR' }).format(Number(value));
}

export function date(value) {
    if (!value) return '—';
    const d = typeof value === 'string' && value.length === 10 ? new Date(`${value}T12:00:00`) : new Date(value);
    return new Intl.DateTimeFormat('fr-BE', { dateStyle: 'medium' }).format(d);
}

export function relative(value) {
    if (!value) return '';
    const diff = (new Date(value).getTime() - Date.now()) / 1000;
    const rtf = new Intl.RelativeTimeFormat('fr', { numeric: 'auto' });
    const units = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60]];
    for (const [unit, secs] of units) {
        if (Math.abs(diff) >= secs) return rtf.format(Math.round(diff / secs), unit);
    }
    return "à l'instant";
}

export function duration(minutes) {
    const m = Number(minutes) || 0;
    const h = Math.floor(m / 60);
    return h ? `${h} h ${String(m % 60).padStart(2, '0')}` : `${m} min`;
}

export const priorityStyles = {
    low: 'bg-slate-50 text-slate-500 ring-slate-500/20',
    normal: 'bg-slate-50 text-slate-600 ring-slate-500/20',
    high: 'bg-orange-50 text-orange-700 ring-orange-600/20',
    urgent: 'bg-red-50 text-red-700 ring-red-600/20',
};
