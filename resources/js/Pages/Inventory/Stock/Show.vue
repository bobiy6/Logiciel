<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ArrowLeftRight, Boxes, ClipboardCheck, History, Pencil, Printer, Settings2, Wrench } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Badge from '../../../Components/Badge.vue';
import Modal from '../../../Components/Modal.vue';
import { useAuth, formatDateTime } from '../../../Composables/useAuth';
import { money } from '../../../Composables/format';
import { movementColors, partStatuses, qty } from '../../../Composables/inventory';

const props = defineProps({ product: Object, levels: Array, parts: Array, movements: Object, store: Object, stores: Array, canViewCost: Boolean });
const { can } = useAuth();
const here = props.levels.find((l) => l.store_id === props.store.id) ?? { quantity: 0, reserved: 0, available: 0, min_quantity: null, reorder_quantity: null, location: null };

const modal = ref(null);
const levelForm = useForm({ min_quantity: here.min_quantity ?? '', reorder_quantity: here.reorder_quantity ?? '', location: here.location ?? '' });
const adjustForm = useForm({ counted: here.quantity, reason: 'Inventaire' });
const transferForm = useForm({ to_store_id: props.stores[0]?.id ?? '', quantity: 1, notes: '' });
const close = { preserveScroll: true, onSuccess: () => (modal.value = null) };
const labelQty = ref(Math.max(1, Math.round(here.quantity) || 1));
</script>

<template>
    <Head :title="product.name" />
    <Link :href="route('stock.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Stock</Link>
    <PageHeader :title="product.name" :subtitle="[product.sku, product.brand, product.category, product.supplier?.name].filter(Boolean).join(' · ')" :icon="Boxes">
        <a :href="route('labels.print', { products: `${product.id}:${labelQty}` })" target="_blank" class="btn-secondary"><Printer class="h-4 w-4" /> Étiquettes</a>
        <button v-if="can('stock.update')" type="button" class="btn-secondary" @click="modal = 'level'"><Settings2 class="h-4 w-4" /> Seuils</button>
        <button v-if="can('stock.update') && stores.length" type="button" class="btn-secondary" @click="modal = 'transfer'"><ArrowLeftRight class="h-4 w-4" /> Transférer</button>
        <button v-if="can('stock.adjust')" type="button" class="btn-primary" @click="modal = 'adjust'"><ClipboardCheck class="h-4 w-4" /> Corriger</button>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="grid gap-4 sm:grid-cols-4">
                <div class="card p-5"><div class="text-sm text-slate-500">En stock</div><div class="mt-1 text-2xl font-bold" :class="here.quantity < 0 ? 'text-red-600' : ''">{{ qty(here.quantity) }}</div></div>
                <div class="card p-5"><div class="text-sm text-slate-500">Réservé</div><div class="mt-1 text-2xl font-bold text-violet-700">{{ qty(here.reserved) }}</div></div>
                <div class="card p-5"><div class="text-sm text-slate-500">Disponible</div><div class="mt-1 text-2xl font-bold" :class="here.min_quantity !== null && here.available <= here.min_quantity ? 'text-amber-600' : 'text-emerald-700'">{{ qty(here.available) }}</div></div>
                <div class="card p-5"><div class="text-sm text-slate-500">Seuil d'alerte</div><div class="mt-1 text-2xl font-bold text-slate-400">{{ here.min_quantity !== null ? qty(here.min_quantity) : '—' }}</div></div>
            </div>

            <div class="card overflow-hidden">
                <div class="card-header"><h2 class="card-title flex items-center gap-2"><History class="h-4 w-4 text-slate-400" /> Mouvements — {{ store.name }}</h2></div>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead class="table-head"><tr><th class="px-4 py-2">Date</th><th class="px-4 py-2">Mouvement</th><th class="px-4 py-2">Référence</th><th class="px-4 py-2 text-right">Quantité</th><th class="px-4 py-2 text-right">Solde</th><th v-if="canViewCost" class="px-4 py-2 text-right">Coût unit.</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="m in movements.data" :key="m.id">
                                <td class="px-4 py-2 whitespace-nowrap text-slate-500">{{ formatDateTime(m.created_at) }}<div class="text-xs">{{ m.user }}</div></td>
                                <td class="px-4 py-2"><Badge :color="movementColors[m.type]">{{ m.label }}</Badge></td>
                                <td class="px-4 py-2 text-slate-600">{{ m.reference || '—' }}<div v-if="m.notes" class="text-xs text-slate-400">{{ m.notes }}</div></td>
                                <td class="px-4 py-2 text-right font-semibold tabular-nums" :class="m.quantity > 0 ? 'text-emerald-700' : 'text-red-600'">{{ m.quantity > 0 ? '+' : '' }}{{ qty(m.quantity) }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">{{ qty(m.balance_after) }}</td>
                                <td v-if="canViewCost" class="px-4 py-2 text-right text-slate-500 tabular-nums">{{ m.unit_cost ? money(m.unit_cost) : '—' }}</td>
                            </tr>
                            <tr v-if="!movements.data.length"><td colspan="6" class="px-4 py-8 text-center text-slate-500">Aucun mouvement dans ce magasin.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <Pagination :links="movements.links" />
        </div>

        <aside class="space-y-6">
            <div class="card p-5 text-sm">
                <h2 class="card-title mb-3">Article</h2>
                <dl class="space-y-2">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Prix de vente TVAC</dt><dd class="font-semibold">{{ money(product.price) }}</dd></div>
                    <div v-if="canViewCost" class="flex justify-between gap-3"><dt class="text-slate-500">Coût moyen HTVA</dt><dd>{{ product.cost_price ? money(product.cost_price) : '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Code-barres</dt><dd class="font-mono">{{ product.barcode || '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Réf. fournisseur</dt><dd>{{ product.supplier_sku || '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Emplacement</dt><dd>{{ here.location || '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">TVA</dt><dd><Badge v-if="product.vat_scheme === 'margin'" color="violet">Régime de la marge</Badge><span v-else>Normale</span></dd></div>
                </dl>
                <div class="mt-4 flex items-center gap-2 border-t border-slate-100 pt-4">
                    <label for="lq" class="text-slate-500">Étiquettes</label>
                    <input id="lq" v-model.number="labelQty" type="number" min="1" max="100" class="input w-20" />
                </div>
            </div>

            <div v-if="levels.length > 1" class="card p-5 text-sm">
                <h2 class="card-title mb-3">Tous les magasins</h2>
                <ul class="divide-y divide-slate-100">
                    <li v-for="l in levels" :key="l.store_id" class="flex justify-between py-2"><span :class="l.store_id === store.id ? 'font-semibold' : ''">{{ l.store }}</span><span class="tabular-nums">{{ qty(l.quantity) }} <span class="text-slate-400">({{ qty(l.available) }} dispo)</span></span></li>
                </ul>
            </div>

            <div class="card p-5 text-sm">
                <h2 class="card-title mb-3 flex items-center gap-2"><Wrench class="h-4 w-4 text-slate-400" /> Réparations en attente</h2>
                <ul v-if="parts.length" class="divide-y divide-slate-100">
                    <li v-for="p in parts" :key="p.id" class="flex items-center justify-between gap-2 py-2">
                        <Link :href="route('tickets.show', p.ticket.id)" class="link">{{ p.ticket.number }}</Link>
                        <span class="truncate text-slate-500">{{ p.ticket.customer }}</span>
                        <Badge :color="partStatuses[p.status][0]">{{ qty(p.quantity) }} · {{ partStatuses[p.status][1] }}</Badge>
                    </li>
                </ul>
                <p v-else class="text-slate-500">Aucun ticket n'attend cet article.</p>
            </div>
        </aside>
    </div>

    <Modal :show="modal === 'level'" title="Seuils et emplacement" @close="modal = null">
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="l-min">Stock minimum (alerte)</label><input id="l-min" v-model="levelForm.min_quantity" inputmode="decimal" class="input" /></div>
            <div><label class="label" for="l-reo">Quantité à commander</label><input id="l-reo" v-model="levelForm.reorder_quantity" inputmode="decimal" class="input" placeholder="Auto" /></div>
            <div class="sm:col-span-2"><label class="label" for="l-loc">Emplacement</label><input id="l-loc" v-model="levelForm.location" class="input" placeholder="Tiroir A3, étagère 2…" /></div>
            <p class="text-xs text-slate-500 sm:col-span-2">Sous le minimum, l'article apparaît dans les alertes et les suggestions de commande.</p>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="modal = null">Annuler</button><button type="button" class="btn-primary" :disabled="levelForm.processing" @click="levelForm.put(route('stock.level', product.id), close)"><Pencil class="h-4 w-4" /> Enregistrer</button></div>
    </Modal>

    <Modal :show="modal === 'adjust'" title="Corriger le stock" @close="modal = null">
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="a-counted">Quantité comptée</label><input id="a-counted" v-model="adjustForm.counted" inputmode="decimal" class="input" /><p v-if="adjustForm.errors.counted" class="mt-1 text-sm text-red-600">{{ adjustForm.errors.counted }}</p></div>
            <div><label class="label" for="a-reason">Raison</label><input id="a-reason" v-model="adjustForm.reason" class="input" /><p v-if="adjustForm.errors.reason" class="mt-1 text-sm text-red-600">{{ adjustForm.errors.reason }}</p></div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="modal = null">Annuler</button><button type="button" class="btn-primary" :disabled="adjustForm.processing" @click="adjustForm.post(route('stock.adjust', product.id), close)">Enregistrer</button></div>
    </Modal>

    <Modal :show="modal === 'transfer'" title="Transférer vers un autre magasin" @close="modal = null">
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="t-store">Vers</label><select id="t-store" v-model="transferForm.to_store_id" class="input"><option v-for="s in stores" :key="s.id" :value="s.id">{{ s.name }}</option></select></div>
            <div><label class="label" for="t-qty">Quantité</label><input id="t-qty" v-model="transferForm.quantity" inputmode="decimal" class="input" /><p v-if="transferForm.errors.quantity" class="mt-1 text-sm text-red-600">{{ transferForm.errors.quantity }}</p></div>
            <div class="sm:col-span-2"><label class="label" for="t-notes">Note</label><input id="t-notes" v-model="transferForm.notes" class="input" /></div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="modal = null">Annuler</button><button type="button" class="btn-primary" :disabled="transferForm.processing" @click="transferForm.post(route('stock.transfer', product.id), close)">Transférer</button></div>
    </Modal>
</template>
