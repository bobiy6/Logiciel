<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { BookOpen, Boxes, CalendarDays, Download, HandCoins, Plus, Search } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Badge from '../../../Components/Badge.vue';
import Modal from '../../../Components/Modal.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date, money } from '../../../Composables/format';
import { buybackStatuses } from '../../../Composables/inventory';

const props = defineProps({ buybacks: Object, filters: Object, conditions: Object, registerName: String, stats: Object });
const { can } = useAuth();
const f = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '' });
let t;
const apply = () => router.get(route('buybacks.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
watch(() => f.search, () => { clearTimeout(t); t = setTimeout(apply, 300); });
watch(() => f.status, apply);

const exporting = ref(false);
const period = reactive({ from: `${new Date().getFullYear()}-01-01`, to: new Date().toISOString().slice(0, 10) });
</script>

<template>
    <Head title="Rachats d'occasion" />
    <PageHeader title="Rachats d'occasion" :subtitle="`${registerName} : vendeur identifié, appareil, prix et signature. Revente sous le régime de la marge.`" :icon="HandCoins">
        <button v-if="can('buybacks.export')" type="button" class="btn-secondary" @click="exporting = true"><Download class="h-4 w-4" /> Exporter le registre</button>
        <Link v-if="can('buybacks.create')" :href="route('buybacks.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau rachat</Link>
    </PageHeader>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-sky-50 text-sky-600"><Boxes class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.in_stock }}</div><div class="text-sm text-slate-500">appareils en stock</div></div></div>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-violet-50 text-violet-600"><CalendarDays class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.month_count }}</div><div class="text-sm text-slate-500">rachats ce mois-ci</div></div></div>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600"><HandCoins class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ money(stats.month_amount) }}</div><div class="text-sm text-slate-500">payés ce mois-ci</div></div></div>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-[1fr_auto]">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" type="search" class="input pl-9" placeholder="Numéro, vendeur, IMEI, n° de série, modèle…" aria-label="Rechercher" />
            </div>
            <select v-model="f.status" class="input md:w-44" aria-label="Statut"><option value="">Tous</option><option v-for="(s, k) in buybackStatuses" :key="k" :value="k">{{ s[1] }}</option></select>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">N°</th><th class="px-6 py-3">Appareil</th><th class="px-6 py-3">Vendeur</th><th class="px-6 py-3">État</th><th class="px-6 py-3 text-right">Acheté</th><th class="px-6 py-3 text-right">Revente</th><th class="px-6 py-3">Statut</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="b in buybacks.data" :key="b.id" class="cursor-pointer hover:bg-slate-50/70" @click="router.visit(route('buybacks.show', b.id))">
                        <td class="px-6 py-3"><Link :href="route('buybacks.show', b.id)" class="font-mono font-medium text-slate-900" @click.stop>{{ b.number }}</Link><div class="text-xs text-slate-500">{{ date(b.date) }}</div></td>
                        <td class="px-6 py-3"><div class="font-medium text-slate-900">{{ b.label }}</div><div class="font-mono text-xs text-slate-500">{{ b.imei ? 'IMEI ' + b.imei : b.serial_number ? 'S/N ' + b.serial_number : '' }}</div></td>
                        <td class="px-6 py-3 text-slate-700">{{ b.seller_name }}</td>
                        <td class="px-6 py-3 text-slate-600">{{ conditions[b.condition] }}</td>
                        <td class="px-6 py-3 text-right tabular-nums">{{ money(b.purchase_price) }}</td>
                        <td class="px-6 py-3 text-right font-semibold tabular-nums">{{ Number(b.resale_price) ? money(b.resale_price) : '—' }}</td>
                        <td class="px-6 py-3"><Badge :color="buybackStatuses[b.status]?.[0]">{{ buybackStatuses[b.status]?.[1] ?? b.status }}</Badge></td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!buybacks.data.length" :icon="BookOpen" title="Registre vide" text="Chaque appareil racheté à un particulier est inscrit ici avec un numéro sans trou, l'identité du vendeur et sa signature.">
                <Link v-if="can('buybacks.create')" :href="route('buybacks.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau rachat</Link>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="buybacks.links" />

    <Modal :show="exporting" title="Exporter le registre" @close="exporting = false">
        <p class="mb-4 text-sm text-slate-600">Fichier CSV à présenter aux autorités sur demande. L'export est journalisé.</p>
        <div class="grid grid-cols-2 gap-4">
            <div><label class="label" for="e-from">Du</label><input id="e-from" v-model="period.from" type="date" class="input" /></div>
            <div><label class="label" for="e-to">Au</label><input id="e-to" v-model="period.to" type="date" class="input" /></div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="exporting = false">Annuler</button><a :href="route('buybacks.export', period)" class="btn-primary" @click="exporting = false"><Download class="h-4 w-4" /> Télécharger</a></div>
    </Modal>
</template>
