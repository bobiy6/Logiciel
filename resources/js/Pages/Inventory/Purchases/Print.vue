<script setup>
import { Head } from '@inertiajs/vue3';
import { date, money } from '../../../Composables/format';
import { qty } from '../../../Composables/inventory';

defineProps({ order: Object, supplier: Object, store: Object, lines: Array });
const printNow = () => window.print();
const closeWindow = () => window.close();
</script>

<template>
    <Head :title="`Bon de commande ${order.number}`" />
    <div class="min-h-screen bg-slate-200 py-8 print:bg-white print:py-0">
        <div class="mx-auto mb-4 flex max-w-[210mm] justify-end gap-2 px-4 print:hidden">
            <button type="button" class="btn-secondary" @click="closeWindow">Fermer</button>
            <button type="button" class="btn-primary" @click="printNow">Imprimer</button>
        </div>
        <article class="mx-auto max-w-[210mm] bg-white p-[14mm] text-[12px] leading-snug text-slate-900 shadow-lg print:max-w-none print:p-0 print:shadow-none">
            <header class="flex items-start justify-between gap-6 border-b-2 border-slate-900 pb-4">
                <div>
                    <div class="text-xl font-bold">{{ store.name }}</div>
                    <div class="text-slate-600">{{ store.legal_name }}<br />{{ store.street }}, {{ store.postal_code }} {{ store.city }}</div>
                    <div class="text-slate-600">{{ [store.phone, store.email].filter(Boolean).join(' · ') }}</div>
                    <div v-if="store.vat_number" class="text-slate-500">TVA {{ store.vat_number }}</div>
                </div>
                <div class="text-right">
                    <div class="text-xs font-semibold tracking-widest text-slate-500 uppercase">Bon de commande</div>
                    <div class="font-mono text-2xl font-bold">{{ order.number }}</div>
                    <div class="text-slate-600">du {{ date(order.date) }}</div>
                    <div v-if="order.expected_at" class="text-slate-600">Livraison souhaitée : {{ date(order.expected_at) }}</div>
                </div>
            </header>
            <section class="mt-6 grid grid-cols-2 gap-6">
                <div />
                <div class="rounded border border-slate-300 p-3">
                    <div class="text-[10px] font-bold tracking-widest text-slate-500 uppercase">Fournisseur</div>
                    <div class="font-semibold">{{ supplier.name }}</div>
                    <div v-if="supplier.contact_name">À l'attention de {{ supplier.contact_name }}</div>
                    <div>{{ supplier.street }}<template v-if="supplier.city">, {{ supplier.postal_code }} {{ supplier.city }}</template></div>
                    <div>{{ [supplier.phone, supplier.email].filter(Boolean).join(' · ') }}</div>
                    <div v-if="supplier.customer_account" class="mt-1">Notre n° client : <strong>{{ supplier.customer_account }}</strong></div>
                </div>
            </section>
            <table class="mt-8 w-full">
                <thead><tr class="border-b-2 border-slate-900 text-left text-[10px] tracking-wider uppercase"><th class="py-2">Réf. fournisseur</th><th class="py-2">Désignation</th><th class="py-2 text-right">Qté</th><th class="py-2 text-right">Prix unit. HTVA</th><th class="py-2 text-right">Total HTVA</th></tr></thead>
                <tbody>
                    <tr v-for="(l, i) in lines" :key="i" class="border-b border-slate-200"><td class="py-2 font-mono">{{ l.supplier_sku || '—' }}</td><td class="py-2">{{ l.description }}</td><td class="py-2 text-right">{{ qty(l.quantity) }}</td><td class="py-2 text-right">{{ money(l.unit_cost) }}</td><td class="py-2 text-right">{{ money(l.total) }}</td></tr>
                </tbody>
                <tfoot><tr><td colspan="4" class="pt-3 text-right font-bold">Total HTVA</td><td class="pt-3 text-right text-base font-bold">{{ money(order.total_net) }}</td></tr></tfoot>
            </table>
            <p v-if="order.notes" class="mt-8 rounded border border-slate-300 p-3 whitespace-pre-line">{{ order.notes }}</p>
            <p class="mt-8 text-slate-500">Merci de rappeler le numéro {{ order.number }} sur le bon de livraison et la facture.</p>
        </article>
    </div>
</template>
