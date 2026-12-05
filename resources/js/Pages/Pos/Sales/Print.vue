<script setup>
import { onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import { money } from '../../../Composables/format';
import { formatDateTime } from '../../../Composables/useAuth';

const props = defineProps({ sale: Object });
const s = props.sale;
const qty = (n) => Number(n).toLocaleString('fr-BE', { maximumFractionDigits: 3 });
const printNow = () => window.print();
const closeWindow = () => window.close();
onMounted(() => setTimeout(() => window.print(), 300));
</script>

<template>
    <Head :title="s.number" />
    <div class="min-h-screen bg-slate-200 py-6 print:bg-white print:py-0">
        <div class="mx-auto mb-3 flex w-[80mm] justify-end gap-2 print:hidden"><button type="button" class="btn-secondary" @click="closeWindow">Fermer</button><button type="button" class="btn-primary" @click="printNow">Imprimer</button></div>
        <article class="mx-auto w-[80mm] bg-white p-[4mm] font-mono text-[11px] leading-tight text-black shadow print:shadow-none">
            <header class="text-center">
                <div class="text-sm font-bold">{{ s.seller.name }}</div>
                <div>{{ s.seller.legal_name }}</div>
                <div>{{ s.seller.street }}</div>
                <div>{{ s.seller.postal_code }} {{ s.seller.city }}</div>
                <div v-if="s.seller.phone">{{ s.seller.phone }}</div>
                <div v-if="s.seller.vat_number">TVA {{ s.seller.vat_number }}</div>
            </header>
            <div v-if="s.duplicate" class="my-2 border-y border-black py-1 text-center text-sm font-bold">DUPLICATA n° {{ s.copy - 1 }}</div>
            <div class="my-2 border-t border-dashed border-black" />
            <div class="flex justify-between"><span>{{ s.type === 'refund' ? 'REMBOURSEMENT' : 'TICKET' }} {{ s.number }}</span></div>
            <div class="flex justify-between"><span>{{ formatDateTime(s.issued_at) }}</span><span>{{ s.user }}</span></div>
            <div v-if="s.buyer">Client : {{ s.buyer.name }}</div>
            <div class="my-2 border-t border-dashed border-black" />
            <div v-for="l in s.lines" :key="l.id" class="mb-1">
                <div>{{ l.description }}</div>
                <div class="flex justify-between"><span>{{ qty(l.quantity) }} x {{ money(l.unit_price) }}<span v-if="Number(l.discount_percent)"> -{{ Number(l.discount_percent) }}%</span> {{ l.margin ? 'M' : Number(l.vat_rate) + '%' }}</span><span>{{ money(l.total) }}</span></div>
            </div>
            <div class="my-2 border-t border-dashed border-black" />
            <div class="flex justify-between text-sm font-bold"><span>TOTAL TVAC</span><span>{{ money(s.total_gross) }}</span></div>
            <div v-for="p in s.payments" :key="p.method" class="flex justify-between"><span>{{ p.label }}</span><span>{{ money(p.amount) }}</span></div>
            <template v-if="s.cash_given"><div class="flex justify-between"><span>Reçu</span><span>{{ money(s.cash_given) }}</span></div><div class="flex justify-between"><span>Rendu</span><span>{{ money(s.change_given) }}</span></div></template>
            <div class="my-2 border-t border-dashed border-black" />
            <table class="w-full"><thead><tr><th class="text-left font-normal">TVA</th><th class="text-right font-normal">Base</th><th class="text-right font-normal">TVA</th></tr></thead>
                <tbody><tr v-for="v in s.vat_breakdown" :key="v.rate"><td>{{ Number(v.rate) }} %</td><td class="text-right">{{ money(v.base) }}</td><td class="text-right">{{ money(v.vat) }}</td></tr></tbody>
            </table>
            <div class="my-2 border-t border-dashed border-black" />
            <div class="text-center">Merci de votre visite !</div>
            <div class="mt-1 text-center text-[9px] break-all">Empreinte {{ s.hash }}</div>
            <div v-for="m in s.mentions" :key="m" class="mt-1 text-center text-[9px]">{{ m }}</div>
        </article>
    </div>
</template>
