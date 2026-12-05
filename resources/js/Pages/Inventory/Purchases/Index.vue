<script setup>
import { reactive, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { AlertTriangle, ClipboardList, FilePen, Plus, Search, ShoppingCart, Truck, Wallet } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Badge from '../../../Components/Badge.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date, money } from '../../../Composables/format';
import { orderStatuses } from '../../../Composables/inventory';

const props = defineProps({ orders: Object, filters: Object, statuses: Object, suppliers: Array, stats: Object });
const { can } = useAuth();
const f = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '', supplier: props.filters.supplier ?? '' });
let t;
const apply = () => router.get(route('purchases.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
watch(() => f.search, () => { clearTimeout(t); t = setTimeout(apply, 300); });
watch(() => [f.status, f.supplier], apply);
</script>

<template>
    <Head title="Commandes fournisseurs" />
    <PageHeader title="Commandes fournisseurs" subtitle="Commandes, réceptions partielles ou totales : le stock et les tickets en attente sont mis à jour." :icon="ShoppingCart">
        <Link v-if="can('suppliers.view')" :href="route('suppliers.index')" class="btn-secondary"><Truck class="h-4 w-4" /> Fournisseurs</Link>
        <Link v-if="can('purchases.create')" :href="route('purchases.suggestions')" class="btn-secondary"><ClipboardList class="h-4 w-4" /> À commander</Link>
        <Link v-if="can('purchases.create')" :href="route('purchases.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouvelle commande</Link>
    </PageHeader>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <button type="button" class="card flex items-center gap-4 p-5 text-left" @click="f.status = 'draft'"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-slate-100 text-slate-600"><FilePen class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.drafts }}</div><div class="text-sm text-slate-500">brouillons à envoyer</div></div></button>
        <button type="button" class="card flex items-center gap-4 p-5 text-left" @click="f.status = 'open'"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-sky-50 text-sky-600"><Truck class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.open }}</div><div class="text-sm text-slate-500">en cours de livraison</div></div></button>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-red-50 text-red-600"><AlertTriangle class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.late }}</div><div class="text-sm text-slate-500">en retard</div></div></div>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600"><Wallet class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ money(stats.open_value) }}</div><div class="text-sm text-slate-500">commandé HTVA en attente</div></div></div>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-[1fr_auto_auto]">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" type="search" class="input pl-9" placeholder="Numéro, référence fournisseur…" aria-label="Rechercher" />
            </div>
            <select v-model="f.status" class="input md:w-48" aria-label="Statut"><option value="">Tous les statuts</option><option value="open">En cours</option><option v-for="(label, k) in statuses" :key="k" :value="k">{{ label }}</option></select>
            <select v-model="f.supplier" class="input md:w-52" aria-label="Fournisseur"><option value="">Tous les fournisseurs</option><option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option></select>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Commande</th><th class="px-6 py-3">Fournisseur</th><th class="px-6 py-3">Statut</th><th class="px-6 py-3">Commandée le</th><th class="px-6 py-3">Livraison prévue</th><th class="px-6 py-3 text-right">Total HTVA</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="o in orders.data" :key="o.id" class="cursor-pointer hover:bg-slate-50/70" @click="router.visit(route('purchases.show', o.id))">
                        <td class="px-6 py-3"><Link :href="route('purchases.show', o.id)" class="font-mono font-medium text-slate-900" @click.stop>{{ o.number }}</Link><div class="text-xs text-slate-500">{{ o.lines_count }} ligne(s)<span v-if="o.supplier_reference"> · réf. {{ o.supplier_reference }}</span></div></td>
                        <td class="px-6 py-3 text-slate-700">{{ o.supplier }}</td>
                        <td class="px-6 py-3"><Badge :color="orderStatuses[o.status][0]">{{ orderStatuses[o.status][1] }}</Badge></td>
                        <td class="px-6 py-3 text-slate-600">{{ date(o.ordered_at) }}</td>
                        <td class="px-6 py-3" :class="o.late ? 'font-semibold text-red-600' : 'text-slate-600'">{{ date(o.expected_at) }}<AlertTriangle v-if="o.late" class="ml-1 inline h-3.5 w-3.5" /></td>
                        <td class="px-6 py-3 text-right font-semibold tabular-nums">{{ money(o.total_net) }}</td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!orders.data.length" :icon="ShoppingCart" title="Aucune commande" text="Créez une commande ou laissez Atelier préparer les commandes à partir des stocks bas et des pièces attendues.">
                <Link v-if="can('purchases.create')" :href="route('purchases.suggestions')" class="btn-primary"><ClipboardList class="h-4 w-4" /> Voir ce qu'il faut commander</Link>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="orders.links" />
</template>
