<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    Activity, AlertTriangle, ArrowRight, Clock, PackageCheck, Plus, Receipt, ShieldCheck, Store, Ticket, UserPlus, Users, Coins, BarChart3, Wrench, FileText, Euro, CircleAlert, FileCheck2, PackageSearch, Truck, HandCoins, MonitorSmartphone, CalendarDays, FileSignature,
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
const workshopCards = computed(() => w.value ? [
    { label: 'Réparations en cours', value: w.value.open, icon: Wrench, color: 'bg-brand-50 text-brand-600', query: { view: 'open' } },
    { label: 'Prêts à récupérer', value: w.value.ready, icon: PackageCheck, color: 'bg-emerald-50 text-emerald-600', query: { view: 'ready' } },
    { label: 'En retard', value: w.value.overdue, icon: AlertTriangle, color: w.value.overdue ? 'bg-red-50 text-red-600' : 'bg-slate-50 text-slate-500', query: { view: 'overdue' } },
    { label: 'Mes tickets', value: w.value.mine, icon: Ticket, color: 'bg-amber-50 text-amber-600', query: { view: 'open', assigned: 'me' } },
] : []);
const customerName = (c) => (c ? (c.type === 'company' && c.company_name ? c.company_name : [c.first_name, c.last_name].filter(Boolean).join(' ')) : '');
const { auth, can } = useAuth();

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

    <!-- Bandeau d'accueil -->
    <div class="relative mb-8 overflow-hidden rounded-2xl bg-gradient-to-br from-brand-600 via-brand-700 to-brand-900 px-6 py-8 text-white shadow-lg shadow-brand-900/20 sm:px-8">
        <div class="absolute -top-16 -right-16 h-56 w-56 rounded-full bg-white/10 blur-2xl" />
        <div class="absolute -bottom-20 left-1/3 h-48 w-48 rounded-full bg-brand-400/20 blur-2xl" />
        <div class="relative flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-medium text-brand-200 first-letter:uppercase">{{ today }}</p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight">{{ greeting }}, {{ firstName }}</h1>
                <p class="mt-2 max-w-xl text-brand-100">
                    <template v-if="auth.current_store">Vous travaillez sur le magasin <strong class="text-white">{{ auth.current_store.name }}</strong>.</template>
                    <template v-else>Bienvenue dans votre espace de gestion.</template>
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link v-if="can('tickets.create')" :href="route('tickets.create')" class="btn bg-white text-brand-700 shadow-sm hover:bg-brand-50">
                    <Plus class="h-4 w-4" /> Nouveau ticket
                </Link>
                <Link v-if="can('customers.view')" :href="route('customers.index')" class="btn bg-white/10 text-white ring-1 ring-white/20 hover:bg-white/20">
                    <Users class="h-4 w-4" /> Clients
                </Link>
                <Link v-else-if="can('users.create')" :href="route('users.create')" class="btn bg-white/10 text-white ring-1 ring-white/20 hover:bg-white/20">
                    <UserPlus class="h-4 w-4" /> Ajouter un utilisateur
                </Link>
            </div>
        </div>
    </div>

    <!-- Atelier -->
    <template v-if="w">
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <Link v-for="c in workshopCards" :key="c.label" :href="route('tickets.index', c.query)" class="card group flex items-center gap-4 p-5 transition hover:shadow-md hover:ring-slate-300">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl" :class="c.color"><component :is="c.icon" class="h-6 w-6" :stroke-width="1.75" /></div>
                <div class="min-w-0 flex-1"><div class="text-sm text-slate-500">{{ c.label }}</div><div class="text-2xl font-bold tracking-tight text-slate-900">{{ c.value }}</div></div>
                <ArrowRight class="h-4 w-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500" />
            </Link>
        </div>
        <div class="mt-6 grid gap-6 lg:grid-cols-5">
            <section class="card lg:col-span-3">
                <div class="card-header">
                    <h2 class="card-title">Dernières réparations</h2>
                    <Link :href="route('tickets.index')" class="link text-sm">Tous les tickets</Link>
                </div>
                <ul v-if="w.latest.length" class="divide-y divide-slate-100">
                    <li v-for="t in w.latest" :key="t.id">
                        <Link :href="route('tickets.show', t.id)" class="flex items-center gap-4 px-6 py-3.5 transition hover:bg-slate-50/70">
                            <span class="font-mono text-sm font-semibold text-brand-700">{{ t.number }}</span>
                            <span class="min-w-0 flex-1 truncate text-sm"><span class="font-medium text-slate-900">{{ customerName(t.customer) }}</span><span class="text-slate-500"> · {{ [t.device?.brand, t.device?.model].filter(Boolean).join(' ') }}</span></span>
                            <StatusPill :status="t.status" />
                        </Link>
                    </li>
                </ul>
                <EmptyState v-else :icon="Ticket" title="Aucune réparation en cours" text="Créez un ticket au dépôt d'un appareil.">
                    <Link v-if="can('tickets.create')" :href="route('tickets.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau ticket</Link>
                </EmptyState>
            </section>
            <section class="card lg:col-span-2">
                <div class="card-header"><h2 class="card-title">Répartition par statut</h2><span class="text-xs text-slate-500">{{ w.today }} dépôt(s) aujourd'hui</span></div>
                <ul class="space-y-3 p-6">
                    <li v-for="s in w.by_status" :key="s.id">
                        <Link :href="route('tickets.index', { status: s.id })" class="block">
                            <div class="mb-1 flex justify-between text-sm"><span class="text-slate-700">{{ s.name }}</span><span class="font-semibold text-slate-900">{{ s.count }}</span></div>
                            <div class="h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full transition-all" :class="colorOf(s.color).bar" :style="{ width: `${(s.count / maxStatus) * 100}%` }" /></div>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </template>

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
