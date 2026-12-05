<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Coins, Gift, Minus, Plus } from '@lucide/vue';
import Modal from './Modal.vue';
import { formatDateTime } from '../Composables/useAuth';
import { money } from '../Composables/format';

/** Solde et historique de points d'un client, ajustement manuel (manager) et vente de pack. */
const props = defineProps({ points: Object, customerId: Number });
const modal = ref(null);
const form = useForm({ points: '', reason: '' });
function openAdjust(sign) {
    form.reset();
    form.clearErrors();
    modal.value = sign;
}
function saveAdjust() {
    form.transform((d) => ({ ...d, points: modal.value === 'remove' ? -Math.abs(Number(d.points)) : Math.abs(Number(d.points)) }))
        .post(route('customers.points.adjust', props.customerId), { preserveScroll: true, onSuccess: () => (modal.value = null) });
}
const sell = (pack) => router.post(route('customers.points.pack', props.customerId), { product_id: pack.id });
const fmt = (n) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 2 }).format(n);
</script>

<template>
    <section class="card p-5">
        <div class="mb-3 flex items-center justify-between">
            <div class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Points</div>
            <div v-if="points.canAdjust" class="flex gap-1">
                <button type="button" class="btn-icon" title="Ajouter des points" aria-label="Ajouter des points" @click="openAdjust('add')"><Plus class="h-4 w-4" /></button>
                <button type="button" class="btn-icon" title="Retirer des points" aria-label="Retirer des points" @click="openAdjust('remove')"><Minus class="h-4 w-4" /></button>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-violet-50 text-violet-600"><Coins class="h-5 w-5" /></div>
            <div>
                <div class="text-2xl font-bold text-slate-900">{{ fmt(points.balance) }} <span class="text-base font-medium text-slate-500">point(s)</span></div>
                <div class="text-xs text-slate-500">soit {{ money(points.balance * points.value) }} · 1 point = {{ money(points.value) }}</div>
            </div>
        </div>
        <div v-if="points.packs.length" class="mt-4 flex flex-wrap gap-2">
            <button v-for="p in points.packs" :key="p.id" type="button" class="btn-secondary text-xs" @click="sell(p)"><Gift class="h-3.5 w-3.5" /> {{ p.name }} · {{ money(p.price) }}</button>
        </div>
        <ul v-if="points.transactions.length" class="mt-4 max-h-72 divide-y divide-slate-100 overflow-y-auto border-t border-slate-100 text-sm">
            <li v-for="t in points.transactions" :key="t.id" class="flex items-start justify-between gap-3 py-2">
                <div class="min-w-0">
                    <div class="font-medium text-slate-800">{{ t.label }}</div>
                    <div class="truncate text-xs text-slate-500">{{ formatDateTime(t.created_at) }}<span v-if="t.reason"> · {{ t.reason }}</span><span v-if="t.user"> · {{ t.user }}</span></div>
                </div>
                <div class="text-right tabular-nums">
                    <div class="font-semibold" :class="t.points > 0 ? 'text-emerald-700' : 'text-red-600'">{{ t.points > 0 ? '+' : '' }}{{ fmt(t.points) }}</div>
                    <div class="text-xs text-slate-400">solde {{ fmt(t.balance_after) }}</div>
                </div>
            </li>
        </ul>
        <p v-else class="mt-3 text-sm text-slate-500">Aucun mouvement de points.</p>

        <Modal :show="!!modal" :title="modal === 'add' ? 'Ajouter des points' : 'Retirer des points'" @close="modal = null">
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="pt-n">Points</label><input id="pt-n" v-model="form.points" inputmode="decimal" class="input" /><p v-if="form.errors.points" class="mt-1 text-sm text-red-600">{{ form.errors.points }}</p></div>
                <div class="sm:col-span-2"><label class="label" for="pt-r">Motif (obligatoire)</label><input id="pt-r" v-model="form.reason" class="input" placeholder="Geste commercial, correction…" /><p v-if="form.errors.reason" class="mt-1 text-sm text-red-600">{{ form.errors.reason }}</p></div>
            </div>
            <p class="mt-3 text-xs text-slate-500">L'opération est inscrite au journal des points et au journal d'audit, avec votre nom.</p>
            <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="modal = null">Annuler</button><button type="button" class="btn-primary" :disabled="form.processing" @click="saveAdjust">Enregistrer</button></div>
        </Modal>
    </section>
</template>
