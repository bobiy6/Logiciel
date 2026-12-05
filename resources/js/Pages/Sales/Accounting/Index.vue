<script setup>
import { computed, reactive, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { BookOpenCheck, Download, FileSpreadsheet } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import { useAuth } from '../../../Composables/useAuth';
import { money } from '../../../Composables/format';

const props = defineProps({ filters: Object, summary: Object, stores: Array, paymentLabels: Object });
const { can } = useAuth();
const f = reactive({ ...props.filters });
watch(() => [f.from, f.to, f.store], () => router.get(route('accounting.index'), f, { preserveState: true, replace: true }));

const iso = (d) => d.toISOString().slice(0, 10);
function preset(kind) {
    const now = new Date();
    if (kind === 'month') { f.from = iso(new Date(now.getFullYear(), now.getMonth(), 1, 12)); f.to = iso(new Date(now.getFullYear(), now.getMonth() + 1, 0, 12)); }
    if (kind === 'last') { f.from = iso(new Date(now.getFullYear(), now.getMonth() - 1, 1, 12)); f.to = iso(new Date(now.getFullYear(), now.getMonth(), 0, 12)); }
    if (kind === 'quarter') { const q = Math.floor(now.getMonth() / 3) * 3; f.from = iso(new Date(now.getFullYear(), q, 1, 12)); f.to = iso(new Date(now.getFullYear(), q + 3, 0, 12)); }
    if (kind === 'year') { f.from = `${now.getFullYear()}-01-01`; f.to = `${now.getFullYear()}-12-31`; }
}
const exportUrl = (type) => route('accounting.export', { type, ...f });
const regimeLabels = { intra_eu: 'Autoliquidation (UE)', export: 'Exportation', franchise: 'Franchise' };
const exports = computed(() => [
    ['journal', 'Journal des ventes', 'Une ligne par facture et note de crédit (CSV, Excel).'],
    ['lines', 'Détail des lignes', 'Chaque ligne avec sa base et sa TVA (CSV).'],
    ['payments', 'Encaissements', 'Paiements et remboursements de la période (CSV).'],
    ['fec', "Fichier des écritures (FEC)", 'Écritures de ventes et de trésorerie, format FEC (obligatoire en France, lisible par la plupart des logiciels comptables).'],
]);
</script>

<template>
    <Head title="Comptabilité" />
    <PageHeader title="Comptabilité et TVA" subtitle="Synthèse de la période et exports pour votre comptable." :icon="BookOpenCheck" />

    <div class="card mb-6 flex flex-wrap items-end gap-4 p-5">
        <div><label class="label" for="from">Du</label><input id="from" v-model="f.from" type="date" class="input" /></div>
        <div><label class="label" for="to">Au</label><input id="to" v-model="f.to" type="date" class="input" /></div>
        <div v-if="stores.length > 1"><label class="label" for="store">Magasin</label>
            <select id="store" v-model="f.store" class="input"><option value="all">Tous mes magasins</option><option v-for="s in stores" :key="s.id" :value="String(s.id)">{{ s.name }}</option></select>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn-secondary" @click="preset('month')">Ce mois</button>
            <button type="button" class="btn-secondary" @click="preset('last')">Mois dernier</button>
            <button type="button" class="btn-secondary" @click="preset('quarter')">Ce trimestre</button>
            <button type="button" class="btn-secondary" @click="preset('year')">Cette année</button>
        </div>
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <div class="card p-5"><div class="text-sm text-slate-500">Chiffre d'affaires HTVA</div><div class="mt-1 text-2xl font-bold tabular-nums">{{ money(summary.totals.net) }}</div><div class="text-xs text-slate-400">{{ summary.counts.invoices }} facture(s), {{ summary.counts.credit_notes }} note(s) de crédit</div></div>
        <div class="card p-5"><div class="text-sm text-slate-500">TVA collectée</div><div class="mt-1 text-2xl font-bold tabular-nums">{{ money(summary.totals.vat) }}</div></div>
        <div class="card p-5"><div class="text-sm text-slate-500">Total TVAC</div><div class="mt-1 text-2xl font-bold tabular-nums">{{ money(summary.totals.gross) }}</div></div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card overflow-hidden">
            <div class="card-header"><h2 class="card-title">TVA par taux</h2></div>
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Taux / régime</th><th class="px-6 py-3 text-right">Base HTVA</th><th class="px-6 py-3 text-right">TVA</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="r in summary.vat" :key="r.key">
                        <td class="px-6 py-3">{{ r.regime === 'normal' ? `${Number(r.rate)} %` : r.regime === 'margin' ? `Régime de la marge ${Number(r.rate)} %` : regimeLabels[r.regime] }}</td>
                        <td class="px-6 py-3 text-right tabular-nums">{{ money(r.base) }}</td>
                        <td class="px-6 py-3 text-right tabular-nums">{{ money(r.vat) }}</td>
                    </tr>
                    <tr v-if="!summary.vat.length"><td colspan="3" class="px-6 py-8 text-center text-slate-500">Aucune facture émise sur la période.</td></tr>
                </tbody>
            </table>
        </section>
        <section class="card overflow-hidden">
            <div class="card-header"><h2 class="card-title">Encaissements</h2></div>
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Moyen</th><th class="px-6 py-3 text-right">Nombre</th><th class="px-6 py-3 text-right">Montant</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="p in summary.payments" :key="p.method"><td class="px-6 py-3">{{ paymentLabels[p.method] ?? p.method }}</td><td class="px-6 py-3 text-right">{{ p.count }}</td><td class="px-6 py-3 text-right tabular-nums">{{ money(p.amount) }}</td></tr>
                    <tr v-if="!summary.payments.length"><td colspan="3" class="px-6 py-8 text-center text-slate-500">Aucun paiement sur la période.</td></tr>
                </tbody>
            </table>
        </section>
    </div>

    <section v-if="can('accounting.export')" class="card mt-6">
        <div class="card-header"><h2 class="card-title">Exports</h2></div>
        <ul class="divide-y divide-slate-100">
            <li v-for="[type, label, text] in exports" :key="type" class="flex items-center justify-between gap-4 px-6 py-4">
                <div class="flex items-start gap-3">
                    <FileSpreadsheet class="mt-0.5 h-5 w-5 text-slate-400" />
                    <div><div class="font-medium text-slate-900">{{ label }}</div><div class="text-sm text-slate-500">{{ text }}</div></div>
                </div>
                <a :href="exportUrl(type)" class="btn-secondary shrink-0"><Download class="h-4 w-4" /> Télécharger</a>
            </li>
        </ul>
    </section>
</template>
