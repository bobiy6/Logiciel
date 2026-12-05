<script setup>
import { reactive, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, Download, Phone, Plus, Search, ShieldCheck, Ticket } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import StatusPill from '../../../Components/StatusPill.vue';
import Avatar from '../../../Components/Avatar.vue';
import Badge from '../../../Components/Badge.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date, priorityStyles } from '../../../Composables/format';

const props = defineProps({ tickets: Object, filters: Object, statuses: Array, priorities: Object });
const { auth, can } = useAuth();
const f = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '', assigned: props.filters.assigned ?? '', view: props.filters.view ?? 'open', store: props.filters.store ?? '' });
const tabs = [['open', 'En cours'], ['ready', 'Prêts à récupérer'], ['overdue', 'En retard'], ['closed', 'Clôturés'], ['all', 'Tous']];

let timer;
const apply = () => router.get(route('tickets.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
watch(() => f.search, () => { clearTimeout(timer); timer = setTimeout(apply, 300); });
watch(() => [f.status, f.assigned, f.view, f.store], apply);
const customerName = (c) => (c ? (c.type === 'company' && c.company_name ? c.company_name : [c.first_name, c.last_name].filter(Boolean).join(' ')) : '');
</script>

<template>
    <Head title="Tickets" />
    <PageHeader title="Tickets de réparation" subtitle="Toutes les réparations du magasin actif." :icon="Ticket">
        <a v-if="can('tickets.export')" :href="route('tickets.export')" class="btn-secondary"><Download class="h-4 w-4" /> Exporter</a>
        <Link v-if="can('tickets.create')" :href="route('tickets.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau ticket</Link>
    </PageHeader>

    <div class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200">
        <button v-for="[key, label] in tabs" :key="key" type="button" class="-mb-px border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap transition"
            :class="f.view === key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-800'" @click="f.view = key">{{ label }}</button>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-[1fr_auto_auto_auto]">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" type="search" class="input pl-9" placeholder="N° de ticket, client, appareil, IMEI…" aria-label="Rechercher" />
            </div>
            <select v-model="f.status" class="input md:w-52" aria-label="Statut"><option value="">Tous les statuts</option><option v-for="s in statuses" :key="s.id" :value="s.id">{{ s.name }}</option></select>
            <select v-model="f.assigned" class="input md:w-44" aria-label="Technicien"><option value="">Tous les techniciens</option><option value="me">Mes tickets</option><option value="none">Non assignés</option></select>
            <select v-if="auth.stores?.length > 1" v-model="f.store" class="input md:w-44" aria-label="Magasin"><option value="">Magasin actif</option><option value="all">Tous mes magasins</option></select>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Ticket</th><th class="px-6 py-3">Client</th><th class="px-6 py-3">Appareil</th><th class="px-6 py-3">Statut</th><th class="px-6 py-3">Technicien</th><th class="px-6 py-3">Échéance</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="t in tickets.data" :key="t.id" class="cursor-pointer transition hover:bg-slate-50/70" @click="router.visit(route('tickets.show', t.id))">
                        <td class="px-6 py-3.5 whitespace-nowrap">
                            <Link :href="route('tickets.show', t.id)" class="font-mono font-semibold text-brand-700" @click.stop>{{ t.number }}</Link>
                            <div class="mt-1 flex gap-1">
                                <span v-if="t.priority !== 'normal'" class="rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase ring-1 ring-inset" :class="priorityStyles[t.priority]">{{ priorities[t.priority] }}</span>
                                <Badge v-if="t.is_warranty" color="emerald"><ShieldCheck class="h-3 w-3" /> Garantie</Badge>
                            </div>
                        </td>
                        <td class="px-6 py-3.5">
                            <div class="font-medium text-slate-900">{{ customerName(t.customer) }}</div>
                            <div v-if="t.customer?.phone || t.customer?.mobile" class="flex items-center gap-1 text-xs text-slate-500"><Phone class="h-3 w-3" />{{ t.customer.phone || t.customer.mobile }}</div>
                        </td>
                        <td class="px-6 py-3.5 text-slate-700">
                            {{ [t.device?.brand, t.device?.model].filter(Boolean).join(' ') || '—' }}
                            <div class="max-w-xs truncate text-xs text-slate-500">{{ t.problem }}</div>
                        </td>
                        <td class="px-6 py-3.5"><StatusPill :status="t.status" /></td>
                        <td class="px-6 py-3.5">
                            <div v-if="t.assignee" class="flex items-center gap-2"><Avatar :name="t.assignee.name" size="sm" /><span class="text-slate-700">{{ t.assignee.name }}</span></div>
                            <span v-else class="text-slate-400">Non assigné</span>
                        </td>
                        <td class="px-6 py-3.5 whitespace-nowrap" :class="t.is_overdue ? 'font-semibold text-red-600' : 'text-slate-600'">
                            <span class="inline-flex items-center gap-1"><AlertTriangle v-if="t.is_overdue" class="h-3.5 w-3.5" />{{ date(t.due_at) }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!tickets.data.length" :icon="Ticket" title="Aucun ticket" :text="f.search ? 'Aucun résultat pour cette recherche.' : 'Créez un ticket au dépôt d\'un appareil.'">
                <Link v-if="can('tickets.create')" :href="route('tickets.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau ticket</Link>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="tickets.links" />
</template>
