<script setup>
import { Head } from '@inertiajs/vue3';
import ReportBody from './ReportBody.vue';
import { money } from '../../../Composables/format';
import { formatDateTime } from '../../../Composables/useAuth';

defineProps({ session: Object, report: Object, store: Object });
const printNow = () => window.print();
const closeWindow = () => window.close();
</script>

<template>
    <Head :title="session.number ?? 'Rapport X'" />
    <div class="min-h-screen bg-slate-200 py-6 print:bg-white print:py-0">
        <div class="mx-auto mb-3 flex w-[80mm] justify-end gap-2 print:hidden"><button type="button" class="btn-secondary" @click="closeWindow">Fermer</button><button type="button" class="btn-primary" @click="printNow">Imprimer</button></div>
        <article class="mx-auto w-[80mm] bg-white p-[4mm] text-[11px] leading-tight text-black shadow print:shadow-none">
            <header class="text-center"><div class="text-sm font-bold">{{ store.name }}</div><div>{{ store.street }}, {{ store.postal_code }} {{ store.city }}</div><div v-if="store.vat_number">TVA {{ store.vat_number }}</div></header>
            <div class="my-2 border-y border-black py-1 text-center text-sm font-bold">{{ session.status === 'closed' ? `RAPPORT Z ${session.number}` : 'RAPPORT X (provisoire)' }}</div>
            <div>Caisse : {{ session.register }}</div>
            <div>Ouverture : {{ formatDateTime(session.opened_at) }} ({{ session.opened_by }})</div>
            <div v-if="session.closed_at">Clôture : {{ formatDateTime(session.closed_at) }} ({{ session.closed_by }})</div>
            <div class="my-2 border-t border-dashed border-black" />
            <ReportBody :report="report" compact />
            <template v-if="session.status === 'closed'">
                <div class="my-2 border-t border-dashed border-black" />
                <div class="flex justify-between"><span>Espèces comptées</span><span>{{ money(session.counted_cash) }}</span></div>
                <div class="flex justify-between font-bold"><span>Écart</span><span>{{ money(session.cash_difference) }}</span></div>
                <div class="flex justify-between"><span>Grand total perpétuel</span><span>{{ money(session.grand_total) }}</span></div>
                <div class="mt-2 text-[9px] break-all">Empreinte {{ session.hash }}</div>
            </template>
        </article>
    </div>
</template>
