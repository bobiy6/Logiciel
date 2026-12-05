<script setup>
import { reactive, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, Plus, Receipt, Search } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Badge from '../../../Components/Badge.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date, money } from '../../../Composables/format';
import { invoiceBadge } from '../../../Composables/sales';

const props = defineProps({ invoices: Object, filters: Object, stats: Object });
const { auth, can } = useAuth();
const f = reactive({ search: props.filters.search ?? '', view: props.filters.view ?? 'all', store: props.filters.store ?? '' });
const tabs = [['all', 'Toutes'], ['drafts', 'Brouillons'], ['unpaid', 'Impayées'], ['overdue', 'En retard'], ...(can('credit_notes.view') ? [['credit_notes', 'Notes de crédit']] : [])];
let t;
const apply = () => router.get(route('invoices.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
watch(() => f.search, () => { clearTimeout(t); t = setTimeout(apply, 300); });
watch(() => [f.view, f.store], apply);
</script>

<template>
    <Head title="Factures" />
    <PageHeader title="Factures et notes de crédit" subtitle="Une facture émise est figée et numérotée sans trou. Les corrections passent par une note de crédit." :icon="Receipt">
        <Link v-if="can('invoices.create')" :href="route('invoices.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouvelle facture</Link>
    </PageHeader>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <button type="button" class="card p-5 text-left transition hover:ring-brand-300" @click="f.view = 'unpaid'">
            <div class="text-sm text-slate-500">Reste à encaisser</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 tabular-nums">{{ money(stats.unpaid) }}</div>
        </button>
        <button type="button" class="card p-5 text-left transition hover:ring-brand-300" @click="f.view = 'overdue'">
            <div class="text-sm text-slate-500">Factures en retard</div>
            <div class="mt-1 flex items-center gap-2 text-2xl font-bold" :class="stats.overdue ? 'text-red-600' : 'text-slate-900'"><AlertTriangle v-if="stats.overdue" class="h-5 w-5" />{{ stats.overdue }}</div>
        </button>
        <button type="button" class="card p-5 text-left transition hover:ring-brand-300" @click="f.view = 'drafts'">
            <div class="text-sm text-slate-500">Brouillons à émettre</div>
            <div class="mt-1 text-2xl font-bold text-slate-900">{{ stats.drafts }}</div>
        </button>
    </div>

    <div class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200">
        <button v-for="[key, label] in tabs" :key="key" type="button" class="-mb-px border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap transition"
            :class="f.view === key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-800'" @click="f.view = key">{{ label }}</button>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-[1fr_auto]">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" type="search" class="input pl-9" placeholder="N° de facture, objet, client…" aria-label="Rechercher" />
            </div>
            <select v-if="auth.stores?.length > 1" v-model="f.store" class="input md:w-44" aria-label="Magasin"><option value="">Magasin actif</option><option value="all">Tous mes magasins</option></select>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Document</th><th class="px-6 py-3">Client</th><th class="px-6 py-3">Échéance</th><th class="px-6 py-3">Statut</th><th class="px-6 py-3 text-right">Total TVAC</th><th class="px-6 py-3 text-right">Solde</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="i in invoices.data" :key="i.id" class="cursor-pointer transition hover:bg-slate-50/70" @click="router.visit(route('invoices.show', i.id))">
                        <td class="px-6 py-3.5 whitespace-nowrap">
                            <Link :href="route('invoices.show', i.id)" class="font-semibold text-brand-700" :class="{ 'font-mono': i.number }" @click.stop>{{ i.number || 'Brouillon' }}</Link>
                            <div class="text-xs text-slate-500">{{ i.type === 'credit_note' ? 'Note de crédit' : i.is_deposit ? "Facture d'acompte" : 'Facture' }}<template v-if="i.issue_date"> · {{ date(i.issue_date) }}</template></div>
                        </td>
                        <td class="px-6 py-3.5">
                            <div class="font-medium text-slate-900">{{ i.customer }}</div>
                            <div class="max-w-xs truncate text-xs text-slate-500">{{ i.title }}</div>
                        </td>
                        <td class="px-6 py-3.5 whitespace-nowrap" :class="i.is_overdue ? 'font-semibold text-red-600' : 'text-slate-600'">{{ date(i.due_date) }}</td>
                        <td class="px-6 py-3.5"><Badge :color="invoiceBadge(i).color">{{ invoiceBadge(i).label }}</Badge></td>
                        <td class="px-6 py-3.5 text-right font-semibold whitespace-nowrap tabular-nums" :class="{ 'text-violet-700': i.type === 'credit_note' }">{{ i.type === 'credit_note' ? '− ' : '' }}{{ money(i.total_gross) }}</td>
                        <td class="px-6 py-3.5 text-right whitespace-nowrap tabular-nums" :class="Number(i.balance) > 0 && i.status !== 'draft' ? 'font-semibold text-slate-900' : 'text-slate-400'">{{ i.status === 'draft' ? '—' : money(i.balance) }}</td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!invoices.data.length" :icon="Receipt" title="Aucune facture" text="Facturez depuis un ticket, un devis accepté, ou créez une facture libre.">
                <Link v-if="can('invoices.create')" :href="route('invoices.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouvelle facture</Link>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="invoices.links" />
</template>
