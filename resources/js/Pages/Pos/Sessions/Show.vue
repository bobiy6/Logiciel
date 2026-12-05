<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Lock, Printer } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Modal from '../../../Components/Modal.vue';
import Badge from '../../../Components/Badge.vue';
import ReportBody from './ReportBody.vue';
import { money } from '../../../Composables/format';
import { formatDateTime, useAuth } from '../../../Composables/useAuth';

const props = defineProps({ session: Object, report: Object, sales: Array, movements: Array });
const { can } = useAuth();
const s = props.session;
const closing = ref(false);
const form = useForm({ counted_cash: '', closing_notes: '' });
const close = () => form.post(route('pos.sessions.close', s.id), { onSuccess: () => (closing.value = false) });
const diff = () => (form.counted_cash === '' ? null : Number(form.counted_cash) - Number(props.report.expected_cash));
const printIt = () => window.open(route('pos.sessions.print', s.id), 'z', 'width=420,height=800');
</script>

<template>
    <Head :title="s.number ?? 'Session de caisse'" />
    <Link :href="route('pos.sessions.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Clôtures</Link>
    <PageHeader :title="s.status === 'open' ? `Rapport X — ${s.register}` : `Rapport Z ${s.number}`" :subtitle="`Ouverte le ${formatDateTime(s.opened_at)} par ${s.opened_by}` + (s.closed_at ? ` · clôturée le ${formatDateTime(s.closed_at)} par ${s.closed_by}` : '')" :icon="Lock">
        <button type="button" class="btn-secondary" @click="printIt"><Printer class="h-4 w-4" /> Imprimer</button>
        <Link v-if="s.status === 'open'" :href="route('pos.terminal')" class="btn-secondary">Retour à la caisse</Link>
        <button v-if="s.status === 'open' && can('pos.close')" type="button" class="btn-primary" @click="closing = true"><Lock class="h-4 w-4" /> Clôturer la caisse</button>
    </PageHeader>

    <div v-if="s.status === 'closed'" class="mb-6 grid gap-4 sm:grid-cols-4">
        <div class="card p-5"><div class="text-sm text-slate-500">Espèces attendues</div><div class="text-xl font-bold">{{ money(s.expected_cash) }}</div></div>
        <div class="card p-5"><div class="text-sm text-slate-500">Espèces comptées</div><div class="text-xl font-bold">{{ money(s.counted_cash) }}</div></div>
        <div class="card p-5"><div class="text-sm text-slate-500">Écart</div><div class="text-xl font-bold" :class="Number(s.cash_difference) < 0 ? 'text-red-600' : Number(s.cash_difference) > 0 ? 'text-amber-700' : 'text-emerald-700'">{{ money(s.cash_difference) }}</div></div>
        <div class="card p-5"><div class="text-sm text-slate-500">Grand total perpétuel</div><div class="text-xl font-bold">{{ money(s.grand_total) }}</div></div>
    </div>

    <div class="card mb-6 p-6"><ReportBody :report="report" /></div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card overflow-hidden lg:col-span-2">
            <h2 class="card-header card-title">Tickets ({{ sales.length }})</h2>
            <table class="min-w-full text-sm">
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="t in sales" :key="t.id"><td class="px-6 py-2"><Link :href="route('pos.sales.show', t.id)" class="font-mono font-medium hover:text-brand-700">{{ t.number }}</Link> <Badge v-if="t.type === 'refund'" color="red">Remb.</Badge></td><td class="px-6 py-2 text-slate-500">{{ formatDateTime(t.issued_at) }}</td><td class="px-6 py-2">{{ t.customer ?? '' }}</td><td class="px-6 py-2 text-slate-500">{{ t.payments.map((p) => p.label).join(', ') }}</td><td class="px-6 py-2 text-right font-medium tabular-nums">{{ money(t.total_gross) }}</td></tr>
                    <tr v-if="!sales.length"><td class="px-6 py-6 text-center text-slate-500">Aucun ticket.</td></tr>
                </tbody>
            </table>
        </section>
        <aside class="space-y-6">
            <section class="card p-5 text-sm">
                <h2 class="card-title mb-2">Mouvements d'espèces</h2>
                <ul class="divide-y divide-slate-100"><li v-for="m in movements" :key="m.id" class="flex justify-between gap-2 py-2"><div><div>{{ m.reason }}</div><div class="text-xs text-slate-500">{{ formatDateTime(m.created_at) }} · {{ m.user }}</div></div><span class="font-medium tabular-nums" :class="m.type === 'in' ? 'text-emerald-700' : 'text-red-600'">{{ m.type === 'in' ? '+' : '−' }}{{ money(m.amount) }}</span></li><li v-if="!movements.length" class="py-2 text-slate-500">Aucun.</li></ul>
            </section>
            <section v-if="s.hash" class="card p-5 text-xs break-all text-slate-500"><div class="mb-1 font-semibold text-slate-700">Empreinte du rapport</div><span class="font-mono">{{ s.hash }}</span><p v-if="s.closing_notes" class="mt-3 text-sm text-slate-700">{{ s.closing_notes }}</p></section>
        </aside>
    </div>

    <Modal :show="closing" title="Clôturer la caisse" @close="closing = false">
        <p class="text-sm text-slate-600">Comptez les espèces présentes dans le tiroir. Le rapport Z sera numéroté et figé : il ne pourra plus être modifié.</p>
        <div class="mt-4 grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="cc">Espèces comptées (€)</label><input id="cc" v-model="form.counted_cash" inputmode="decimal" class="input text-lg" /><p v-if="form.errors.counted_cash" class="mt-1 text-sm text-red-600">{{ form.errors.counted_cash }}</p></div>
            <div class="rounded-xl bg-slate-50 p-3 text-sm"><div class="text-slate-500">Attendu : <strong>{{ money(report.expected_cash) }}</strong></div><div v-if="diff() !== null" :class="diff() === 0 ? 'text-emerald-700' : 'text-red-600'">Écart : <strong>{{ money(diff()) }}</strong></div></div>
            <div class="sm:col-span-2"><label class="label" for="cn">Remarque</label><input id="cn" v-model="form.closing_notes" class="input" placeholder="Explication d'un écart…" /></div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="closing = false">Annuler</button><button type="button" class="btn-primary" :disabled="form.processing || form.counted_cash === ''" @click="close">Clôturer</button></div>
    </Modal>
</template>
