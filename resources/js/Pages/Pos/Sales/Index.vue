<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowLeft, Download, Receipt, Search } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import Badge from '../../../Components/Badge.vue';
import { money } from '../../../Composables/format';
import { formatDateTime, useAuth } from '../../../Composables/useAuth';

const props = defineProps({ sales: Object, filters: Object });
const { can } = useAuth();
const search = ref(props.filters.search ?? '');
let t;
watch(search, (v) => { clearTimeout(t); t = setTimeout(() => router.get(route('pos.sales.index'), v ? { search: v } : {}, { preserveState: true, replace: true }), 300); });
const from = ref(new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10));
const to = ref(new Date().toISOString().slice(0, 10));
</script>

<template>
    <Head title="Tickets de caisse" />
    <Link :href="route('pos.terminal')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Caisse</Link>
    <PageHeader title="Tickets de caisse" subtitle="Chaque ticket est figé et chaîné au précédent ; une erreur se corrige par un remboursement." :icon="Receipt">
        <Link :href="route('pos.sessions.index')" class="btn-secondary">Clôtures (Z)</Link>
    </PageHeader>
    <div class="card overflow-hidden">
        <div class="flex flex-col gap-3 border-b border-slate-100 p-4 lg:flex-row lg:items-center lg:justify-between">
            <div class="relative lg:w-80"><Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" /><input v-model="search" type="search" class="input pl-9" placeholder="Numéro ou client…" aria-label="Rechercher" /></div>
            <div v-if="can('pos.export')" class="flex flex-wrap items-center gap-2 text-sm">
                <span class="text-slate-500">Archive du</span><input v-model="from" type="date" class="input w-auto" aria-label="Du" /><span class="text-slate-500">au</span><input v-model="to" type="date" class="input w-auto" aria-label="Au" />
                <a :href="route('pos.sales.export', { from, to })" class="btn-secondary"><Download class="h-4 w-4" /> Exporter</a>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Ticket</th><th class="px-6 py-3">Date</th><th class="px-6 py-3">Client</th><th class="px-6 py-3">Paiement</th><th class="px-6 py-3">Caisse / vendeur</th><th class="px-6 py-3 text-right">Total</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="s in sales.data" :key="s.id" class="cursor-pointer hover:bg-slate-50/70" @click="router.visit(route('pos.sales.show', s.id))">
                        <td class="px-6 py-3 font-mono font-medium">{{ s.number }} <Badge v-if="s.type === 'refund'" color="red">Remboursement</Badge></td>
                        <td class="px-6 py-3 whitespace-nowrap">{{ formatDateTime(s.issued_at) }}</td>
                        <td class="px-6 py-3">{{ s.customer ?? '—' }}</td>
                        <td class="px-6 py-3">{{ s.methods }}</td>
                        <td class="px-6 py-3 text-slate-500">{{ s.register }} · {{ s.user }}</td>
                        <td class="px-6 py-3 text-right font-semibold tabular-nums" :class="s.total_gross < 0 ? 'text-red-600' : ''">{{ money(s.total_gross) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-if="!sales.data.length" :icon="Receipt" title="Aucun ticket" text="Les ventes encaissées en caisse apparaîtront ici." />
    </div>
    <Pagination :links="sales.links" />
</template>
