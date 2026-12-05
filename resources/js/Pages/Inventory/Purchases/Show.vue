<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeft, Ban, PackageCheck, Pencil, Printer, Send, ShoppingCart, Trash2, Truck } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Badge from '../../../Components/Badge.vue';
import Modal from '../../../Components/Modal.vue';
import { useAuth, formatDateTime } from '../../../Composables/useAuth';
import { date, money } from '../../../Composables/format';
import { orderStatuses, partStatuses, qty } from '../../../Composables/inventory';

const props = defineProps({ order: Object, lines: Array, receipts: Array, statuses: Object });
const { can } = useAuth();
const o = computed(() => props.order);
const open = computed(() => ['ordered', 'partial'].includes(o.value.status));

const receiving = ref(false);
const receiveForm = useForm({ quantities: {}, delivery_note: '' });
function startReceive(all = true) {
    receiveForm.quantities = Object.fromEntries(props.lines.map((l) => [l.id, all ? l.remaining : 0]));
    receiveForm.delivery_note = '';
    receiving.value = true;
}
const receive = () => receiveForm.post(route('purchases.receive', o.value.id), { preserveScroll: true, onSuccess: () => (receiving.value = false) });
const markOrdered = () => router.post(route('purchases.ordered', o.value.id), {}, { preserveScroll: true });
function cancel() {
    if (window.confirm(`Annuler la commande ${o.value.number} ? Les pièces attendues par des tickets repasseront « à commander ».`)) router.post(route('purchases.cancel', o.value.id), {}, { preserveScroll: true });
}
function destroy() {
    if (window.confirm(`Supprimer le brouillon ${o.value.number} ?`)) router.delete(route('purchases.destroy', o.value.id));
}
const receivedPct = (l) => (l.quantity ? Math.min(100, (l.quantity_received / l.quantity) * 100) : 0);
</script>

<template>
    <Head :title="`Commande ${order.number}`" />
    <Link :href="route('purchases.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Commandes</Link>
    <PageHeader :title="`Commande ${order.number}`" :subtitle="`${order.supplier.name}${order.creator ? ' · créée par ' + order.creator : ''}`" :icon="ShoppingCart">
        <a :href="route('purchases.print', order.id)" target="_blank" class="btn-secondary"><Printer class="h-4 w-4" /> Bon de commande</a>
        <template v-if="order.status === 'draft'">
            <button v-if="can('purchases.delete')" type="button" class="btn-secondary hover:text-red-600" @click="destroy"><Trash2 class="h-4 w-4" /> Supprimer</button>
            <Link v-if="can('purchases.update')" :href="route('purchases.edit', order.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Modifier</Link>
            <button v-if="can('purchases.update')" type="button" class="btn-primary" :disabled="!lines.length" @click="markOrdered"><Send class="h-4 w-4" /> Marquer envoyée</button>
        </template>
        <template v-if="open">
            <button v-if="can('purchases.update') && order.status === 'ordered'" type="button" class="btn-secondary" @click="cancel"><Ban class="h-4 w-4" /> Annuler</button>
            <button v-if="can('purchases.receive')" type="button" class="btn-primary" @click="startReceive(true)"><PackageCheck class="h-4 w-4" /> Réceptionner</button>
        </template>
    </PageHeader>

    <div v-if="order.late" class="mb-6 flex items-center gap-3 rounded-xl bg-red-50 px-4 py-3 text-sm text-red-800 ring-1 ring-red-200"><AlertTriangle class="h-5 w-5 shrink-0" /> Livraison attendue le {{ date(order.expected_at) }} : la commande est en retard. Relancez le fournisseur.</div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card overflow-hidden">
                <div class="card-header"><h2 class="card-title">Articles</h2><Badge :color="orderStatuses[order.status][0]">{{ orderStatuses[order.status][1] }}</Badge></div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="table-head"><tr><th class="px-4 py-2">Article</th><th class="px-4 py-2">Reçu</th><th class="px-4 py-2 text-right">Prix unit.</th><th class="px-4 py-2 text-right">Total HTVA</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="l in lines" :key="l.id">
                                <td class="px-4 py-3">
                                    <Link v-if="l.product" :href="route('stock.show', l.product.id)" class="font-medium text-slate-900 hover:text-brand-700">{{ l.description }}</Link><span v-else>{{ l.description }}</span>
                                    <div class="text-xs text-slate-500">{{ [l.product?.sku, l.supplier_sku && 'réf. fourn. ' + l.supplier_sku].filter(Boolean).join(' · ') }}</div>
                                    <div v-if="l.tickets.length" class="mt-1 flex flex-wrap gap-1">
                                        <Link v-for="t in l.tickets" :key="t.id" :href="route('tickets.show', t.id)"><Badge :color="partStatuses[t.status]?.[0]">Ticket {{ t.number }}</Badge></Link>
                                    </div>
                                </td>
                                <td class="w-44 px-4 py-3">
                                    <div class="flex justify-between text-xs"><span class="font-semibold tabular-nums">{{ qty(l.quantity_received) }} / {{ qty(l.quantity) }}</span><span v-if="l.remaining > 0 && open" class="text-amber-600">reste {{ qty(l.remaining) }}</span></div>
                                    <div class="mt-1 h-1.5 rounded-full bg-slate-100"><div class="h-1.5 rounded-full" :class="receivedPct(l) >= 100 ? 'bg-emerald-500' : 'bg-amber-500'" :style="{ width: receivedPct(l) + '%' }" /></div>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ money(l.unit_cost) }}</td>
                                <td class="px-4 py-3 text-right font-medium tabular-nums">{{ money(l.total) }}</td>
                            </tr>
                        </tbody>
                        <tfoot><tr class="border-t border-slate-200"><td colspan="3" class="px-4 py-3 text-right font-semibold">Total HTVA</td><td class="px-4 py-3 text-right text-base font-bold tabular-nums">{{ money(order.total_net) }}</td></tr></tfoot>
                    </table>
                </div>
            </div>

            <div v-if="receipts.length" class="card p-5">
                <h2 class="card-title mb-4 flex items-center gap-2"><Truck class="h-4 w-4 text-slate-400" /> Réceptions</h2>
                <ol class="space-y-4 border-l-2 border-slate-100 pl-4">
                    <li v-for="r in receipts" :key="r.id" class="text-sm">
                        <div class="font-medium text-slate-900">{{ formatDateTime(r.created_at) }} <span class="font-normal text-slate-500">— {{ r.user }}<span v-if="r.delivery_note"> · bon de livraison {{ r.delivery_note }}</span></span></div>
                        <ul class="mt-1 text-slate-600"><li v-for="(x, i) in r.lines" :key="i">{{ qty(x.quantity) }} × {{ x.description }}</li></ul>
                    </li>
                </ol>
            </div>
        </div>

        <aside class="space-y-6">
            <div class="card p-5 text-sm">
                <h2 class="card-title mb-3">Suivi</h2>
                <dl class="space-y-2">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Envoyée le</dt><dd>{{ order.ordered_at ? formatDateTime(order.ordered_at) : '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Livraison prévue</dt><dd :class="order.late ? 'font-semibold text-red-600' : ''">{{ date(order.expected_at) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Reçue le</dt><dd>{{ order.received_at ? formatDateTime(order.received_at) : '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Réf. fournisseur</dt><dd>{{ order.supplier_reference || '—' }}</dd></div>
                </dl>
                <p v-if="order.notes" class="mt-4 rounded-lg bg-slate-50 p-3 whitespace-pre-line text-slate-600">{{ order.notes }}</p>
            </div>
            <div class="card p-5 text-sm">
                <h2 class="card-title mb-3">Fournisseur</h2>
                <Link :href="route('suppliers.show', order.supplier.id)" class="link font-medium">{{ order.supplier.name }}</Link>
                <div v-if="order.supplier.contact_name" class="text-slate-600">{{ order.supplier.contact_name }}</div>
                <div class="text-slate-600">{{ [order.supplier.phone, order.supplier.email].filter(Boolean).join(' · ') }}</div>
                <div v-if="order.supplier.customer_account" class="mt-2 text-slate-500">N° client : {{ order.supplier.customer_account }}</div>
            </div>
        </aside>
    </div>

    <Modal :show="receiving" title="Réceptionner la livraison" max-width="max-w-2xl" @close="receiving = false">
        <p class="mb-4 text-sm text-slate-600">Indiquez les quantités reçues dans ce colis. Le stock est augmenté, le coût moyen recalculé et les pièces attendues par des tickets sont réservées automatiquement.</p>
        <div class="divide-y divide-slate-100">
            <div v-for="l in lines.filter((x) => x.remaining > 0)" :key="l.id" class="flex items-center justify-between gap-4 py-2 text-sm">
                <div class="min-w-0"><div class="truncate font-medium">{{ l.description }}</div><div class="text-xs text-slate-500">Reste à recevoir : {{ qty(l.remaining) }}</div></div>
                <input v-model="receiveForm.quantities[l.id]" inputmode="decimal" class="input w-24 text-right" :aria-label="`Quantité reçue pour ${l.description}`" />
            </div>
        </div>
        <div class="mt-4"><label class="label" for="r-dn">N° de bon de livraison</label><input id="r-dn" v-model="receiveForm.delivery_note" class="input" /></div>
        <p v-if="receiveForm.errors.quantities" class="mt-2 text-sm text-red-600">{{ receiveForm.errors.quantities }}</p>
        <div class="mt-6 flex flex-wrap justify-between gap-2">
            <button type="button" class="btn-secondary" @click="startReceive(false)">Tout à zéro</button>
            <div class="flex gap-2"><button type="button" class="btn-secondary" @click="receiving = false">Annuler</button><button type="button" class="btn-primary" :disabled="receiveForm.processing" @click="receive"><PackageCheck class="h-4 w-4" /> Valider la réception</button></div>
        </div>
    </Modal>
</template>
