<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Package, Plus, ShoppingCart, X } from '@lucide/vue';
import Badge from './Badge.vue';
import ProductPicker from './ProductPicker.vue';
import { useAuth } from '../Composables/useAuth';
import { date, money } from '../Composables/format';
import { partStatuses, qty } from '../Composables/inventory';

/** Pièces prévues pour la réparation : réservées si en stock, sinon à commander. */
const props = defineProps({ parts: Array, ticketId: Number, closed: Boolean });
const { can, feature } = useAuth();
const picking = ref(false);
const editable = computed(() => !props.closed && can('tickets.update'));
const awaiting = computed(() => props.parts.filter((p) => p.status === 'awaiting').length);

function add(p) {
    picking.value = false;
    router.post(route('tickets.parts.store', props.ticketId), { product_id: p.id, quantity: 1 }, { preserveScroll: true });
}
function remove(p) {
    if (window.confirm(`Retirer « ${p.product?.name} » du ticket ? La réservation est libérée.`)) router.delete(route('ticket-parts.destroy', p.id), { preserveScroll: true });
}
const order = () => router.post(route('tickets.parts.order', props.ticketId), {}, { preserveScroll: true });
</script>

<template>
    <section class="card p-5">
        <div class="mb-3 flex items-center justify-between">
            <div class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Pièces</div>
            <button v-if="editable" type="button" class="btn-icon" aria-label="Ajouter une pièce" title="Ajouter une pièce" @click="picking = true"><Plus class="h-4 w-4" /></button>
        </div>
        <ul v-if="parts.length" class="divide-y divide-slate-100">
            <li v-for="p in parts" :key="p.id" class="flex items-start gap-3 py-2 text-sm">
                <Package class="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                <div class="min-w-0 flex-1">
                    <Link v-if="p.product && can('stock.view')" :href="route('stock.show', p.product.id)" class="font-medium text-slate-900 hover:text-brand-700">{{ qty(p.quantity) }} × {{ p.product.name }}</Link>
                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                        <Badge :color="partStatuses[p.status][0]">{{ partStatuses[p.status][1] }}</Badge>
                        <span v-if="p.order" class="text-xs text-slate-500"><Link :href="route('purchases.show', p.order.id)" class="link">{{ p.order.number }}</Link><span v-if="p.order.expected_at"> · prévue le {{ date(p.order.expected_at) }}</span></span>
                        <span v-if="p.invoiced" class="text-xs text-emerald-700">facturée</span>
                    </div>
                </div>
                <span class="text-slate-600 tabular-nums">{{ money(p.unit_price * p.quantity) }}</span>
                <button v-if="editable && ['awaiting', 'ordered', 'reserved'].includes(p.status)" type="button" class="btn-icon -my-1 hover:text-red-600" aria-label="Retirer la pièce" @click="remove(p)"><X class="h-4 w-4" /></button>
            </li>
        </ul>
        <p v-else class="text-sm text-slate-500">Aucune pièce. Les pièces en stock sont réservées pour ce ticket ; les autres passent « à commander ».</p>
        <button v-if="awaiting && feature('purchases') && can('purchases.create')" type="button" class="btn-secondary mt-3 w-full justify-center" @click="order"><ShoppingCart class="h-4 w-4" /> Commander {{ awaiting }} pièce(s) manquante(s)</button>
        <p v-if="parts.length" class="mt-3 text-xs text-slate-500">Les pièces réservées sont ajoutées à la facture du ticket et sorties du stock à la restitution.</p>

        <ProductPicker :show="picking" stock-only title="Ajouter une pièce au ticket" @close="picking = false" @pick="add" />
    </section>
</template>
