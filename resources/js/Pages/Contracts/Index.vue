<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlarmClock, Clock, Download, FileSignature, Plus, Search, Wallet } from '@lucide/vue';
import PageHeader from '../../Components/PageHeader.vue';
import Pagination from '../../Components/Pagination.vue';
import EmptyState from '../../Components/EmptyState.vue';
import Badge from '../../Components/Badge.vue';
import { useAuth } from '../../Composables/useAuth';
import { date, money } from '../../Composables/format';
import { contractStatusColors, hours } from '../../Composables/contracts';

const props = defineProps({ contracts: Object, stats: Object, filters: Object, statuses: Object, types: Object });
const { can } = useAuth();
const search = ref(props.filters.search ?? '');
const go = (extra = {}) => router.get(route('contracts.index'), { search: search.value || undefined, status: props.filters.status, ...extra }, { preserveState: true, replace: true });
let t;
watch(search, () => { clearTimeout(t); t = setTimeout(() => go(), 300); });
const tabs = { active: 'Actifs', expiring: 'Bientôt expirés', expired: 'Expirés', renewed: 'Renouvelés', cancelled: 'Résiliés', all: 'Tous' };
</script>

<template>
    <Head title="Contrats" />
    <PageHeader title="Contrats" subtitle="Maintenance et assistance : période, heures incluses, reconduction et alertes d'échéance." :icon="FileSignature">
        <a v-if="can('contracts.export')" :href="route('contracts.export')" class="btn-secondary"><Download class="h-4 w-4" /> Exporter</a>
        <Link v-if="can('contracts.create')" :href="route('contracts.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau contrat</Link>
    </PageHeader>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600"><FileSignature class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.active }}</div><div class="text-sm text-slate-500">contrats actifs</div></div></div>
        <button type="button" class="card flex items-center gap-4 p-5 text-left hover:ring-amber-300" @click="go({ status: 'expiring' })"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 text-amber-600"><AlarmClock class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.expiring }}</div><div class="text-sm text-slate-500">expirent dans 30 jours</div></div></button>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-brand-50 text-brand-600"><Wallet class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ money(stats.yearly) }}</div><div class="text-sm text-slate-500">revenu annuel récurrent</div></div></div>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-sky-50 text-sky-600"><Clock class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ hours(stats.hours_used) }}</div><div class="text-sm text-slate-500">d'interventions ce mois</div></div></div>
    </div>

    <div class="card overflow-hidden">
        <div class="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center lg:justify-between">
            <nav class="flex flex-wrap gap-1">
                <button v-for="(label, key) in tabs" :key="key" type="button" class="rounded-lg px-3 py-1.5 text-sm font-medium" :class="filters.status === key ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-50'" @click="go({ status: key })">{{ label }}</button>
            </nav>
            <div class="relative lg:w-72"><Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" /><input v-model="search" type="search" class="input pl-9" placeholder="Numéro, objet, client…" aria-label="Rechercher" /></div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Contrat</th><th class="px-6 py-3">Client</th><th class="px-6 py-3">Période</th><th class="px-6 py-3">Heures</th><th class="px-6 py-3 text-right">Prix</th><th class="px-6 py-3">Statut</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="c in contracts.data" :key="c.id" class="cursor-pointer hover:bg-slate-50/70" @click="router.visit(route('contracts.show', c.id))">
                        <td class="px-6 py-3"><div class="font-medium text-slate-900">{{ c.title }}</div><div class="text-xs text-slate-500">{{ c.number }} · {{ c.type_label }}</div></td>
                        <td class="px-6 py-3"><Link :href="route('customers.show', c.customer.id)" class="hover:text-brand-700" @click.stop>{{ c.customer.name }}</Link></td>
                        <td class="px-6 py-3 whitespace-nowrap">{{ date(c.starts_on) }} → {{ date(c.ends_on) }}<div v-if="c.status === 'active'" class="text-xs" :class="c.expiring ? 'font-medium text-amber-700' : 'text-slate-500'">{{ c.days_left >= 0 ? `${c.days_left} jour(s) restant(s)` : 'échu' }}<span v-if="c.auto_renew"> · reconduction auto</span></div></td>
                        <td class="px-6 py-3 whitespace-nowrap"><template v-if="c.included_minutes !== null">{{ hours(c.used_minutes) }} / {{ hours(c.included_minutes) }}<div class="mt-1 h-1.5 w-24 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full" :class="c.remaining_minutes < 0 ? 'bg-red-500' : 'bg-brand-500'" :style="{ width: Math.min(100, (c.used_minutes / Math.max(1, c.included_minutes)) * 100) + '%' }" /></div></template><span v-else class="text-slate-400">{{ hours(c.used_minutes) }} utilisées</span></td>
                        <td class="px-6 py-3 text-right tabular-nums">{{ c.price ? money(c.price) : '—' }}</td>
                        <td class="px-6 py-3"><Badge :color="c.expiring ? 'amber' : contractStatusColors[c.status]">{{ c.expiring ? 'Expire bientôt' : c.status_label }}</Badge></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-if="!contracts.data.length" :icon="FileSignature" title="Aucun contrat" text="Créez un contrat de maintenance ou d'assistance depuis cette page ou depuis la fiche d'un client." />
    </div>
    <Pagination :links="contracts.links" />
</template>
