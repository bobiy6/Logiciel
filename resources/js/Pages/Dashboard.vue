<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Activity, AlertTriangle, ArrowRight, Clock, PackageCheck, Plus, Receipt, ShieldCheck, Store, Ticket, UserPlus, Users, Coins, BarChart3, Wrench, FileText, Euro, CircleAlert, FileCheck2, PackageSearch, Truck, HandCoins, MonitorSmartphone, CalendarDays, FileSignature, Search, Package, CalendarClock, Hammer,
} from '@lucide/vue';
import StatusPill from '../Components/StatusPill.vue';
import { colorOf, date, money } from '../Composables/format';
import Avatar from '../Components/Avatar.vue';
import Badge from '../Components/Badge.vue';
import EmptyState from '../Components/EmptyState.vue';
import { formatDateTime, useAuth } from '../Composables/useAuth';
import { actorName, auditLabel } from '../Composables/auditLabels';

const props = defineProps({ stats: { type: Object, required: true }, widgets: { type: Object, default: () => ({}) }, recentActivity: { type: Array, default: () => [] } });
const w = computed(() => props.widgets?.workshop);
const sales = computed(() => props.widgets?.sales);
const salesCards = computed(() => {
    const out = [];
    const i = sales.value?.invoices;
    const q = sales.value?.quotes;
    if (i) {
        out.push({ label: "Chiffre d'affaires HTVA du mois", value: money(i.revenue_month), icon: Euro, color: 'bg-emerald-50 text-emerald-600', href: route('invoices.index') });
        out.push({ label: `Impayés (${i.unpaid_count})`, value: money(i.unpaid_amount), icon: Receipt, color: 'bg-amber-50 text-amber-600', href: route('invoices.index', { view: 'unpaid' }) });
        out.push({ label: 'Factures en retard', value: i.overdue_count, icon: CircleAlert, color: i.overdue_count ? 'bg-red-50 text-red-600' : 'bg-slate-50 text-slate-500', href: route('invoices.index', { view: 'overdue' }) });
    }
    if (q) {
        out.push({ label: `Devis en attente · ${q.accepted} accepté(s)`, value: q.pending, icon: FileText, color: 'bg-sky-50 text-sky-600', href: route('quotes.index', { status: 'sent' }) });
    }
    return out;
});
const inv = computed(() => props.widgets?.inventory);
const inventoryCards = computed(() => {
    const d = inv.value;
    if (!d) return [];
    const out = [];
    if (d.low_stock !== undefined) {
        out.push({ label: 'Articles sous le seuil', value: d.low_stock, icon: AlertTriangle, color: d.low_stock ? 'bg-amber-50 text-amber-600' : 'bg-slate-50 text-slate-500', href: route('stock.index', { view: 'low' }) });
        out.push({ label: 'Pièces à commander', value: d.awaiting_parts, icon: PackageSearch, color: d.awaiting_parts ? 'bg-orange-50 text-orange-600' : 'bg-slate-50 text-slate-500', href: route('purchases.suggestions') });
    }
    if (d.open_orders !== undefined) {
        out.push({ label: d.late_orders ? `Commandes en cours · ${d.late_orders} en retard` : 'Commandes en cours', value: d.open_orders, icon: Truck, color: d.late_orders ? 'bg-red-50 text-red-600' : 'bg-sky-50 text-sky-600', href: route('purchases.index', { status: 'open' }) });
    }
    if (d.buybacks_in_stock !== undefined) {
        out.push({ label: "Appareils d'occasion en stock", value: d.buybacks_in_stock, icon: HandCoins, color: 'bg-violet-50 text-violet-600', href: route('buybacks.index', { status: 'in_stock' }) });
    }
    return out;
});
const p5 = computed(() => props.widgets?.pos);
const phase5Cards = computed(() => {
    const d = p5.value;
    if (!d) return [];
    const out = [];
    if (d.pos_today !== undefined) {
        out.push({ label: d.pos_open_sessions ? `Caisse du jour · ${d.pos_open_sessions} caisse(s) ouverte(s)` : 'Caisse du jour · fermée', value: money(d.pos_today), icon: MonitorSmartphone, color: 'bg-emerald-50 text-emerald-600', href: route('pos.terminal') });
    }
    if (d.appointments_today !== undefined) {
        out.push({ label: "Rendez-vous aujourd'hui", value: d.appointments_today, icon: CalendarDays, color: 'bg-sky-50 text-sky-600', href: route('appointments.index') });
    }
    if (d.contracts_expiring !== undefined) {
        out.push({ label: 'Contrats à échéance (30 j)', value: d.contracts_expiring, icon: FileSignature, color: d.contracts_expiring ? 'bg-amber-50 text-amber-600' : 'bg-slate-50 text-slate-500', href: route('contracts.index') });
    }
    return out;
});
const maxStatus = computed(() => Math.max(1, ...(w.value?.by_status ?? []).map((s) => s.count)));
const customerName = (c) => (c ? (c.type === 'company' && c.company_name ? c.company_name : [c.first_name, c.last_name].filter(Boolean).join(' ')) : '');
const { auth, can, feature } = useAuth();

// Tuiles d'actions rapides (selon les droits et modules actifs). Couleurs fixes, identiques dans les trois thèmes.
const tileStyle = (t) => ({ backgroundImage: `linear-gradient(135deg, ${t.bg[0]}, ${t.bg[1]})` });
const tiles = computed(() => [
    { key: 'new', label: 'Nouveau ticket', hint: 'Dépôt d\'un appareil', icon: Plus, bg: ['#6366f1', '#4338ca'], href: can('tickets.create') ? route('tickets.create') : null },
    { key: 'pos', label: 'Encaisser', hint: 'Caisse comptoir', icon: MonitorSmartphone, bg: ['#10b981', '#047857'], href: can('pos.view') && feature('pos') ? route('pos.terminal') : null },
    { key: 'pickup', label: 'Retrait client', hint: w.value ? `${w.value.ready} prêt(s)` : 'Appareils prêts', icon: PackageCheck, bg: ['#f59e0b', '#ea580c'], href: can('tickets.view') ? route('tickets.index', { view: 'ready' }) : null },
    { key: 'rdv', label: 'Rendez-vous', hint: p5.value?.appointments_today !== undefined ? `${p5.value.appointments_today} aujourd'hui` : 'Agenda', icon: CalendarDays, bg: ['#0ea5e9', '#0369a1'], href: can('appointments.view') && feature('appointments') ? route('appointments.index') : null },
    { key: 'search', label: 'Rechercher', icon: Search, bg: ['#475569', '#1e293b'], href: can('tickets.view') || can('customers.view') ? '#' : null },
    { key: 'stock', label: 'Stock', hint: inv.value?.low_stock ? `${inv.value.low_stock} sous le seuil` : 'Pièces et articles', icon: Package, bg: ['#8b5cf6', '#6d28d9'], href: can('stock.view') && feature('stock') ? route('stock.index') : null },
].filter((t) => t.href));
const search = ref('');
function runSearch() {
    const q = search.value.trim();
    if (!q) return;
    router.get(can('tickets.view') ? route('tickets.index') : route('customers.index'), { search: q });
}
const deviceName = (d) => [d?.brand, d?.model].filter(Boolean).join(' ');
const dueLabel = (t) => {
    if (!t.due_at) return null;
    const d = new Date(t.due_at);
    const today = new Date(); today.setHours(0, 0, 0, 0);
    if (d < today) return { text: 'En retard', cls: 'text-red-600' };
    return { text: `Pour le ${date(t.due_at)}`, cls: 'text-slate-500' };
};

const hour = new Date().getHours();
const greeting = hour < 12 ? 'Bonjour' : hour < 18 ? 'Bon après-midi' : 'Bonsoir';
const firstName = computed(() => auth.value.user.name.split(' ')[0]);
const today = new Intl.DateTimeFormat('fr-BE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date());

const cards = computed(() => [
    { label: 'Magasins actifs', value: props.stats.stores, icon: Store, color: 'bg-brand-50 text-brand-600', route: can('stores.view') ? 'stores.index' : null },
    { label: 'Utilisateurs actifs', value: props.stats.users, icon: Users, color: 'bg-emerald-50 text-emerald-600', route: can('users.view') ? 'users.index' : null },
    { label: 'Grades', value: props.stats.roles, icon: ShieldCheck, color: 'bg-amber-50 text-amber-600', route: can('roles.view') ? 'roles.index' : null },
    { label: "Actions aujourd'hui", value: props.stats.actions_today ?? '—', icon: Activity, color: 'bg-sky-50 text-sky-600', route: can('audit.view') ? 'audit.index' : null },
]);

const upcoming = [
    { icon: FileCheck2, title: 'Facturation électronique', text: 'Peppol (BE) et Factur-X (FR)' },
    { icon: BarChart3, title: 'Statistiques', text: 'Chiffre d\'affaires, techniciens, commissions' },
    { icon: ShieldCheck, title: 'Sauvegardes et finitions', text: 'Relecture comptable BE et FR, objectifs' },
];
</script>

<template>
    <Head title="Tableau de bord" />

    <!-- En-tête -->
    <div class="mb-6 flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-sm font-medium text-slate-500 first-letter:uppercase">{{ today }}</p>
            <h1 class="mt-0.5 text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">{{ greeting }}, {{ firstName }}</h1>
        </div>
        <p v-if="auth.current_store" class="text-sm text-slate-500">Magasin <strong class="font-semibold text-slate-700">{{ auth.current_store.name }}</strong></p>
    </div>

    <!-- Tuiles d'actions -->
    <div v-if="tiles.length" class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 xl:grid-cols-6">
        <template v-for="t in tiles" :key="t.key">
            <form v-if="t.key === 'search'" class="flex min-h-32 flex-col justify-between rounded-2xl p-4 text-white shadow-sm" :style="tileStyle(t)" @submit.prevent="runSearch">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15"><Search class="h-5 w-5" :stroke-width="2" /></div>
                <div>
                    <label for="dash-search" class="text-base font-semibold">{{ t.label }}</label>
                    <input id="dash-search" v-model="search" type="search" placeholder="N° ticket, client, IMEI…" class="mt-1.5 w-full rounded-lg border-0 bg-white/15 px-2.5 py-1.5 text-sm text-white placeholder:text-white/60 focus:bg-white/25 focus:ring-2 focus:ring-white/50 focus:outline-none" />
                </div>
            </form>
            <Link v-else :href="t.href" class="group flex min-h-32 flex-col justify-between rounded-2xl p-4 text-white shadow-sm transition hover:-translate-y-0.5 hover:shadow-lg" :style="tileStyle(t)">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/15 transition group-hover:bg-white/25"><component :is="t.icon" class="h-5 w-5" :stroke-width="2" /></div>
                <div>
                    <div class="text-base font-semibold">{{ t.label }}</div>
                    <div class="text-sm text-white/75">{{ t.hint }}</div>
                </div>
            </Link>
        </template>
    </div>

    <!-- Atelier : prêts, en cours, aujourd'hui -->
    <div v-if="w || p5?.appointments_list" class="mt-6 grid gap-6 lg:grid-cols-3">
        <section v-if="w" class="card">
            <div class="card-header">
                <h2 class="card-title flex items-center gap-2"><PackageCheck class="h-5 w-5 text-emerald-500" /> Prêts à récupérer</h2>
                <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">{{ w.ready }}</span>
            </div>
            <ul v-if="w.ready_list?.length" class="divide-y divide-slate-100">
                <li v-for="t in w.ready_list" :key="t.id" class="flex items-center gap-3 px-5 py-3">
                    <Link :href="route('tickets.show', t.id)" class="min-w-0 flex-1">
                        <div class="truncate text-sm font-medium text-slate-900">{{ customerName(t.customer) }}</div>
                        <div class="truncate text-xs text-slate-500"><span class="font-mono text-brand-700">{{ t.number }}</span> · {{ deviceName(t.device) }}</div>
                    </Link>
                    <Link v-if="can('tickets.change_status')" :href="route('tickets.show', { ticket: t.id, pickup: 1 })" class="btn shrink-0 bg-emerald-600 px-3 py-1.5 text-xs text-white hover:bg-emerald-700">Remettre au client</Link>
                </li>
            </ul>
            <EmptyState v-else :icon="PackageCheck" title="Rien à rendre" text="Les appareils prêts apparaîtront ici." />
        </section>

        <section v-if="w" class="card">
            <div class="card-header">
                <h2 class="card-title flex items-center gap-2"><Hammer class="h-5 w-5 text-brand-500" /> En atelier</h2>
                <Link :href="route('tickets.index', { view: 'open' })" class="link text-sm">{{ w.open }} en cours</Link>
            </div>
            <ul v-if="w.workshop_list?.length" class="divide-y divide-slate-100">
                <li v-for="t in w.workshop_list" :key="t.id">
                    <Link :href="route('tickets.show', t.id)" class="flex items-center gap-3 px-5 py-3 transition hover:bg-slate-50/70">
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium text-slate-900">{{ deviceName(t.device) || customerName(t.customer) }}</div>
                            <div class="truncate text-xs text-slate-500">
                                <span class="font-mono text-brand-700">{{ t.number }}</span>
                                <template v-if="t.assignee"> · {{ t.assignee.name }}</template>
                                <template v-if="dueLabel(t)"> · <span :class="dueLabel(t).cls">{{ dueLabel(t).text }}</span></template>
                            </div>
                        </div>
                        <StatusPill :status="t.status" />
                    </Link>
                </li>
            </ul>
            <EmptyState v-else :icon="Wrench" title="Atelier vide" text="Aucune réparation en cours.">
                <Link v-if="can('tickets.create')" :href="route('tickets.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau ticket</Link>
            </EmptyState>
        </section>

        <section class="card">
            <div class="card-header">
                <h2 class="card-title flex items-center gap-2"><CalendarClock class="h-5 w-5 text-sky-500" /> Aujourd'hui</h2>
                <span v-if="w" class="text-xs text-slate-500">{{ w.today }} dépôt(s)</span>
            </div>
            <ul v-if="p5?.appointments_list?.length" class="divide-y divide-slate-100">
                <li v-for="a in p5.appointments_list" :key="a.id" class="flex items-center gap-3 px-5 py-3">
                    <span class="w-12 shrink-0 rounded-lg bg-sky-50 py-1 text-center text-sm font-semibold text-sky-700">{{ a.time }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-medium text-slate-900">{{ a.name }}</div>
                        <div class="truncate text-xs text-slate-500">{{ [a.reason, a.device].filter(Boolean).join(' · ') }}</div>
                    </div>
                </li>
            </ul>
            <div v-else class="space-y-2 p-5">
                <p class="text-sm text-slate-500">Aucun rendez-vous prévu aujourd'hui.</p>
            </div>
            <div v-if="w" class="grid grid-cols-2 gap-3 border-t border-slate-100 p-5">
                <Link :href="route('tickets.index', { view: 'overdue' })" class="rounded-xl p-3 ring-1 ring-slate-200 transition hover:ring-slate-300">
                    <div class="text-xs text-slate-500">En retard</div>
                    <div class="text-xl font-bold" :class="w.overdue ? 'text-red-600' : 'text-slate-900'">{{ w.overdue }}</div>
                </Link>
                <Link :href="route('tickets.index', { view: 'open', assigned: 'me' })" class="rounded-xl p-3 ring-1 ring-slate-200 transition hover:ring-slate-300">
                    <div class="text-xs text-slate-500">Mes tickets</div>
                    <div class="text-xl font-bold text-slate-900">{{ w.mine }}</div>
                </Link>
            </div>
        </section>
    </div>

    <!-- Répartition par statut -->
    <section v-if="w?.by_status?.length" class="card mt-6">
        <div class="card-header"><h2 class="card-title">Répartition par statut</h2><Link :href="route('tickets.index')" class="link text-sm">Tous les tickets</Link></div>
        <ul class="grid gap-x-8 gap-y-3 p-6 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="s in w.by_status" :key="s.id">
                <Link :href="route('tickets.index', { status: s.id })" class="block">
                    <div class="mb-1 flex justify-between text-sm"><span class="text-slate-700">{{ s.name }}</span><span class="font-semibold text-slate-900">{{ s.count }}</span></div>
                    <div class="h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full transition-all" :class="colorOf(s.color).bar" :style="{ width: `${(s.count / maxStatus) * 100}%` }" /></div>
                </Link>
            </li>
        </ul>
    </section>

    <!-- Ventes -->
    <template v-if="salesCards.length">
        <h2 class="mt-10 mb-4 text-sm font-semibold tracking-wide text-slate-500 uppercase">Ventes</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Link v-for="c in salesCards" :key="c.label" :href="c.href" class="card group flex items-center gap-4 p-5 transition hover:shadow-md hover:ring-slate-300">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl" :class="c.color"><component :is="c.icon" class="h-6 w-6" :stroke-width="1.75" /></div>
                <div class="min-w-0 flex-1"><div class="text-sm text-slate-500">{{ c.label }}</div><div class="text-2xl font-bold tracking-tight text-slate-900">{{ c.value }}</div></div>
                <ArrowRight class="h-4 w-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500" />
            </Link>
        </div>
        <p v-if="sales.invoices?.drafts" class="mt-3 text-sm text-slate-500">{{ sales.invoices.drafts }} facture(s) en brouillon à émettre — <Link :href="route('invoices.index', { view: 'drafts' })" class="link">voir</Link></p>
    </template>
    <!-- Caisse et relation client -->
    <template v-if="phase5Cards.length">
        <h2 class="mt-10 mb-4 text-sm font-semibold tracking-wide text-slate-500 uppercase">Caisse et relation client</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <Link v-for="c in phase5Cards" :key="c.label" :href="c.href" class="card group flex items-center gap-4 p-5 transition hover:shadow-md hover:ring-slate-300">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl" :class="c.color"><component :is="c.icon" class="h-6 w-6" :stroke-width="1.75" /></div>
                <div class="min-w-0 flex-1"><div class="text-sm text-slate-500">{{ c.label }}</div><div class="text-2xl font-bold tracking-tight text-slate-900">{{ c.value }}</div></div>
                <ArrowRight class="h-4 w-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500" />
            </Link>
        </div>
    </template>
    <!-- Stock et achats -->
    <template v-if="inventoryCards.length">
        <h2 class="mt-10 mb-4 text-sm font-semibold tracking-wide text-slate-500 uppercase">Stock et achats</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Link v-for="c in inventoryCards" :key="c.label" :href="c.href" class="card group flex items-center gap-4 p-5 transition hover:shadow-md hover:ring-slate-300">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl" :class="c.color"><component :is="c.icon" class="h-6 w-6" :stroke-width="1.75" /></div>
                <div class="min-w-0 flex-1"><div class="text-sm text-slate-500">{{ c.label }}</div><div class="text-2xl font-bold tracking-tight text-slate-900">{{ c.value }}</div></div>
                <ArrowRight class="h-4 w-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500" />
            </Link>
        </div>
    </template>
    <h2 v-if="(w || salesCards.length) && (can('stores.view') || can('users.view'))" class="mt-10 mb-4 text-sm font-semibold tracking-wide text-slate-500 uppercase">Administration</h2>

    <!-- Indicateurs -->
    <div v-if="!w || can('stores.view') || can('users.view')" class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <component
            :is="c.route ? Link : 'div'"
            v-for="c in cards"
            :key="c.label"
            :href="c.route ? route(c.route) : undefined"
            class="card group flex items-center gap-4 p-5 transition"
            :class="{ 'hover:shadow-md hover:ring-slate-300': c.route }"
        >
            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl" :class="c.color">
                <component :is="c.icon" class="h-6 w-6" :stroke-width="1.75" />
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-sm text-slate-500">{{ c.label }}</div>
                <div class="text-2xl font-bold tracking-tight text-slate-900">{{ c.value }}</div>
            </div>
            <ArrowRight v-if="c.route" class="h-4 w-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500" />
        </component>
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-5">
        <!-- Activité récente -->
        <section class="card lg:col-span-3">
            <div class="card-header">
                <h2 class="card-title">Activité récente</h2>
                <Link v-if="can('audit.view')" :href="route('audit.index')" class="link text-sm">Tout voir</Link>
            </div>
            <ul v-if="recentActivity.length" class="divide-y divide-slate-100">
                <li v-for="a in recentActivity" :key="a.id" class="flex items-center gap-4 px-6 py-3.5">
                    <Avatar :name="actorName(a.user_name)" size="sm" />
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm text-slate-900">
                            <span class="font-medium">{{ actorName(a.user_name) }}</span>
                            <span v-if="a.subject_label" class="text-slate-500"> · {{ a.subject_label }}</span>
                        </div>
                        <div class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-500">
                            <Clock class="h-3 w-3" />{{ formatDateTime(a.created_at) }}
                        </div>
                    </div>
                    <Badge :color="auditLabel(a.action).color">{{ auditLabel(a.action).label }}</Badge>
                </li>
            </ul>
            <EmptyState v-else :icon="Activity" title="Aucune activité à afficher" :text="can('audit.view') ? 'Les actions importantes apparaîtront ici.' : 'Le journal est réservé aux personnes autorisées.'" />
        </section>

        <!-- Prochainement -->
        <section class="card lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Prochaines étapes</h2>
                <Badge color="brand">Feuille de route</Badge>
            </div>
            <ul class="space-y-1 p-3">
                <li v-for="u in upcoming" :key="u.title" class="flex items-start gap-3 rounded-xl p-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                        <component :is="u.icon" class="h-[18px] w-[18px]" :stroke-width="1.75" />
                    </div>
                    <div>
                        <div class="text-sm font-medium text-slate-900">{{ u.title }}</div>
                        <div class="text-xs text-slate-500">{{ u.text }}</div>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
