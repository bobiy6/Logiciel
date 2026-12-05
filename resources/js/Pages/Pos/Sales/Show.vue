<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Printer, Receipt, Undo2 } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Modal from '../../../Components/Modal.vue';
import Badge from '../../../Components/Badge.vue';
import { money } from '../../../Composables/format';
import { formatDateTime, useAuth } from '../../../Composables/useAuth';

const props = defineProps({ sale: Object, refundable: Array, openSession: Object, methods: Object });
const { can } = useAuth();
const s = props.sale;
const qty = (n) => Number(n).toLocaleString('fr-BE', { maximumFractionDigits: 3 });
const printIt = () => window.open(route('pos.sales.print', s.id), 'receipt', 'width=420,height=720');
const refunding = ref(false);
const form = useForm({ session_id: props.openSession?.id, method: Object.keys(props.methods)[0], reason: '', quantities: Object.fromEntries(props.refundable.map((l) => [l.id, 0])) });
const leftOf = (id) => props.refundable.find((l) => l.id === id)?.left ?? 0;
const refundTotal = computed(() => s.lines.reduce((sum, l) => sum + (Number(form.quantities[l.id] || 0) / Number(l.quantity)) * Number(l.total), 0));
const submit = () => form.post(route('pos.sales.refund', s.id), { preserveScroll: true, onSuccess: () => (refunding.value = false) });
</script>

<template>
    <Head :title="s.number" />
    <Link :href="route('pos.sales.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Tickets</Link>
    <PageHeader :title="`${s.type === 'refund' ? 'Remboursement' : 'Ticket'} ${s.number}`" :subtitle="`${formatDateTime(s.issued_at)} · ${s.register} · ${s.user}`" :icon="Receipt">
        <button type="button" class="btn-secondary" @click="printIt"><Printer class="h-4 w-4" /> Imprimer</button>
        <button v-if="refundable.length && can('pos.create')" type="button" class="btn-primary" :disabled="!openSession" :title="openSession ? '' : 'Ouvrez la caisse pour rembourser'" @click="refunding = true"><Undo2 class="h-4 w-4" /> Rembourser</button>
    </PageHeader>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card overflow-hidden lg:col-span-2">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Article</th><th class="px-6 py-3 text-right">Qté</th><th class="px-6 py-3 text-right">Prix</th><th class="px-6 py-3 text-right">TVA</th><th class="px-6 py-3 text-right">Total</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="l in s.lines" :key="l.id"><td class="px-6 py-3">{{ l.description }}<span v-if="Number(l.discount_percent)" class="text-xs text-slate-500"> (remise {{ Number(l.discount_percent) }} %)</span></td><td class="px-6 py-3 text-right tabular-nums">{{ qty(l.quantity) }}</td><td class="px-6 py-3 text-right tabular-nums">{{ money(l.unit_price) }}</td><td class="px-6 py-3 text-right text-slate-500">{{ l.margin ? 'marge' : Number(l.vat_rate) + ' %' }}</td><td class="px-6 py-3 text-right font-medium tabular-nums">{{ money(l.total) }}</td></tr>
                </tbody>
                <tfoot class="border-t border-slate-200 text-sm">
                    <tr><td colspan="4" class="px-6 py-2 text-right text-slate-500">dont TVA</td><td class="px-6 py-2 text-right tabular-nums">{{ money(s.total_vat) }}</td></tr>
                    <tr><td colspan="4" class="px-6 py-2 text-right font-semibold">Total TVAC</td><td class="px-6 py-2 text-right text-lg font-bold tabular-nums">{{ money(s.total_gross) }}</td></tr>
                </tfoot>
            </table>
        </div>
        <aside class="space-y-4">
            <section class="card space-y-2 p-5 text-sm">
                <div class="mb-1 text-xs font-semibold tracking-wide text-slate-500 uppercase">Paiement</div>
                <div v-for="p in s.payments" :key="p.method" class="flex justify-between"><span>{{ p.label }}</span><span class="font-medium tabular-nums">{{ money(p.amount) }}</span></div>
                <div v-if="s.cash_given" class="flex justify-between text-slate-500"><span>Reçu / rendu</span><span class="tabular-nums">{{ money(s.cash_given) }} / {{ money(s.change_given) }}</span></div>
            </section>
            <section class="card space-y-2 p-5 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">Client</span><Link v-if="s.customer" :href="route('customers.show', s.customer.id)" class="link">{{ s.customer.name }}</Link><span v-else>—</span></div>
                <div v-if="s.refunded_sale" class="flex justify-between"><span class="text-slate-500">Rembourse</span><Link :href="route('pos.sales.show', s.refunded_sale.id)" class="link">{{ s.refunded_sale.number }}</Link></div>
                <div v-for="r in s.refunds" :key="r.id" class="flex justify-between"><span class="text-slate-500">Remboursement</span><Link :href="route('pos.sales.show', r.id)" class="link">{{ r.number }} ({{ money(r.total_gross) }})</Link></div>
                <div class="pt-2 text-xs break-all text-slate-400">Empreinte : <span class="font-mono">{{ s.hash }}</span></div>
            </section>
            <Badge v-if="s.type === 'refund'" color="red">Remboursement</Badge>
        </aside>
    </div>

    <Modal :show="refunding" title="Rembourser" @close="refunding = false">
        <table class="min-w-full text-sm">
            <tbody class="divide-y divide-slate-100">
                <tr v-for="l in s.lines.filter((l) => leftOf(l.id) > 0)" :key="l.id">
                    <td class="py-2">{{ l.description }}<div class="text-xs text-slate-500">{{ qty(leftOf(l.id)) }} remboursable(s)</div></td>
                    <td class="w-24 py-2"><input v-model="form.quantities[l.id]" inputmode="decimal" class="input text-right" :aria-label="`Quantité à rembourser : ${l.description}`" /></td>
                </tr>
            </tbody>
        </table>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="r-m">Rendu en</label><select id="r-m" v-model="form.method" class="input"><option v-for="(label, k) in methods" :key="k" :value="k">{{ label }}</option></select></div>
            <div><label class="label" for="r-r">Motif</label><input id="r-r" v-model="form.reason" class="input" /></div>
        </div>
        <p v-if="Object.keys(form.errors).length" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ Object.values(form.errors)[0] }}</p>
        <div class="mt-6 flex items-center justify-between"><span class="text-sm">À rendre : <strong>{{ money(refundTotal) }}</strong></span><div class="flex gap-2"><button type="button" class="btn-secondary" @click="refunding = false">Annuler</button><button type="button" class="btn-primary" :disabled="form.processing || refundTotal <= 0" @click="submit">Rembourser</button></div></div>
    </Modal>
</template>
