<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeftRight, Boxes, ClipboardCheck, Download, Hourglass, Lock, PackageSearch, Printer, Search, ShoppingCart, Upload, Wallet } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Badge from '../../../Components/Badge.vue';
import Modal from '../../../Components/Modal.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { useAuth } from '../../../Composables/useAuth';
import { money } from '../../../Composables/format';
import { qty } from '../../../Composables/inventory';

const props = defineProps({ items: Object, filters: Object, categories: Array, stats: Object, stores: Array, store: Object, canViewCost: Boolean });
const { can, feature } = useAuth();
const f = reactive({ search: props.filters.search ?? '', view: props.filters.view ?? '', category: props.filters.category ?? '' });
let t;
const apply = () => router.get(route('stock.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
watch(() => f.search, () => { clearTimeout(t); t = setTimeout(apply, 300); });
watch(() => [f.view, f.category], apply);

const views = { '': 'Tous les articles', in_stock: 'En stock', low: 'Sous le seuil', negative: 'Stock négatif', used: "Appareils d'occasion" };

// Correction (inventaire) et transfert.
const action = ref(null);
const adjustForm = useForm({ counted: '', reason: '' });
const transferForm = useForm({ to_store_id: '', quantity: 1, notes: '' });
function openAdjust(item) {
    action.value = { type: 'adjust', item };
    adjustForm.reset();
    adjustForm.clearErrors();
    adjustForm.counted = item.quantity;
    adjustForm.reason = 'Inventaire';
}
function openTransfer(item) {
    action.value = { type: 'transfer', item };
    transferForm.reset();
    transferForm.clearErrors();
    transferForm.to_store_id = props.stores[0]?.id ?? '';
}
const done = { preserveScroll: true, onSuccess: () => (action.value = null) };
const submitAction = () => (action.value.type === 'adjust'
    ? adjustForm.post(route('stock.adjust', action.value.item.id), done)
    : transferForm.post(route('stock.transfer', action.value.item.id), done));

// Sélection pour étiquettes.
const selected = ref({});
const selectedIds = computed(() => Object.keys(selected.value).filter((k) => selected.value[k]));
const labelsUrl = computed(() => route('labels.print', { products: selectedIds.value.map((id) => `${id}:${Math.max(1, Math.round(props.items.data.find((i) => String(i.id) === id)?.quantity || 1))}`).join(',') }));

const stockColor = (i) => (i.quantity < 0 ? 'text-red-600' : i.min_quantity !== null && i.available <= i.min_quantity ? 'text-amber-600' : 'text-slate-900');
</script>

<template>
    <Head title="Stock" />
    <PageHeader title="Stock" :subtitle="`Magasin : ${store.name}. Quantités, réservations pour les tickets et seuils d'alerte.`" :icon="Boxes">
        <Link v-if="feature('purchases') && can('purchases.create')" :href="route('purchases.suggestions')" class="btn-secondary"><ShoppingCart class="h-4 w-4" /> À commander</Link>
        <Link v-if="can('stock.update')" :href="route('stock.import')" class="btn-secondary"><Upload class="h-4 w-4" /> Importer</Link>
        <a v-if="can('stock.export')" :href="route('stock.export')" class="btn-secondary"><Download class="h-4 w-4" /> Exporter</a>
    </PageHeader>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-sky-50 text-sky-600"><Boxes class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.products }}</div><div class="text-sm text-slate-500">articles en stock</div></div></div>
        <button type="button" class="card flex items-center gap-4 p-5 text-left transition hover:ring-amber-300" @click="f.view = 'low'"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-amber-50 text-amber-600"><AlertTriangle class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.low }}</div><div class="text-sm text-slate-500">sous le seuil</div></div></button>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-violet-50 text-violet-600"><Lock class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.reserved }}</div><div class="text-sm text-slate-500">pièces réservées</div></div></div>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-orange-50 text-orange-600"><Hourglass class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.awaiting }}</div><div class="text-sm text-slate-500">pièces attendues</div></div></div>
        <div v-if="canViewCost" class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600"><Wallet class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ money(stats.value) }}</div><div class="text-sm text-slate-500">valeur d'achat HTVA</div></div></div>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-[1fr_auto_auto]">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" type="search" class="input pl-9" placeholder="Nom, référence, code-barres…" aria-label="Rechercher" />
            </div>
            <select v-model="f.view" class="input md:w-52" aria-label="Vue"><option v-for="(label, k) in views" :key="k" :value="k">{{ label }}</option></select>
            <select v-model="f.category" class="input md:w-48" aria-label="Catégorie"><option value="">Toutes les catégories</option><option v-for="c in categories" :key="c" :value="c">{{ c }}</option></select>
        </div>
        <div v-if="selectedIds.length" class="flex items-center justify-between gap-3 border-b border-slate-100 bg-brand-50/50 px-4 py-2 text-sm">
            <span>{{ selectedIds.length }} article(s) sélectionné(s)</span>
            <a :href="labelsUrl" target="_blank" class="btn-secondary"><Printer class="h-4 w-4" /> Étiquettes</a>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head">
                    <tr>
                        <th class="w-10 px-4 py-3"></th>
                        <th class="px-4 py-3">Article</th>
                        <th class="px-4 py-3">Emplacement</th>
                        <th class="px-4 py-3 text-right">En stock</th>
                        <th class="px-4 py-3 text-right">Réservé</th>
                        <th class="px-4 py-3 text-right">Disponible</th>
                        <th class="px-4 py-3 text-right">Seuil</th>
                        <th class="px-4 py-3 text-right">Prix TVAC</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="i in items.data" :key="i.id" class="hover:bg-slate-50/70">
                        <td class="px-4 py-3"><input v-model="selected[i.id]" type="checkbox" class="rounded border-slate-300 text-brand-600" :aria-label="`Sélectionner ${i.name}`" /></td>
                        <td class="px-4 py-3">
                            <Link :href="route('stock.show', i.id)" class="font-medium text-slate-900 hover:text-brand-700">{{ i.name }}</Link>
                            <Badge v-if="i.vat_scheme === 'margin'" color="violet" class="ml-2">Occasion</Badge>
                            <div class="text-xs text-slate-500">{{ [i.sku, i.brand, i.supplier].filter(Boolean).join(' · ') || '—' }}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ i.location || '—' }}</td>
                        <td class="px-4 py-3 text-right font-semibold tabular-nums" :class="stockColor(i)">{{ qty(i.quantity) }}</td>
                        <td class="px-4 py-3 text-right text-slate-500 tabular-nums">{{ i.reserved ? qty(i.reserved) : '—' }}</td>
                        <td class="px-4 py-3 text-right tabular-nums" :class="stockColor(i)">
                            {{ qty(i.available) }}
                            <AlertTriangle v-if="i.min_quantity !== null && i.available <= i.min_quantity" class="ml-1 inline h-3.5 w-3.5 text-amber-500" />
                        </td>
                        <td class="px-4 py-3 text-right text-slate-500 tabular-nums">{{ i.min_quantity !== null ? qty(i.min_quantity) : '—' }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ money(i.price) }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button v-if="can('stock.adjust')" type="button" class="btn-icon" aria-label="Corriger le stock" title="Corriger (inventaire)" @click="openAdjust(i)"><ClipboardCheck class="h-4 w-4" /></button>
                            <button v-if="can('stock.update') && stores.length" type="button" class="btn-icon" aria-label="Transférer" title="Transférer vers un autre magasin" @click="openTransfer(i)"><ArrowLeftRight class="h-4 w-4" /></button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!items.data.length" :icon="PackageSearch" title="Aucun article" text="Les articles du catalogue marqués « suivi en stock » apparaissent ici. Importez votre stock existant depuis un fichier CSV.">
                <Link v-if="can('stock.update')" :href="route('stock.import')" class="btn-primary"><Upload class="h-4 w-4" /> Importer un CSV</Link>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="items.links" />

    <Modal :show="!!action" :title="action?.type === 'adjust' ? 'Corriger le stock' : 'Transférer vers un autre magasin'" @close="action = null">
        <p class="mb-4 text-sm text-slate-600"><strong class="text-slate-900">{{ action?.item.name }}</strong> — actuellement {{ qty(action?.item.quantity) }} en stock.</p>
        <div v-if="action?.type === 'adjust'" class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="a-counted">Quantité comptée</label><input id="a-counted" v-model="adjustForm.counted" inputmode="decimal" class="input" /><p v-if="adjustForm.errors.counted" class="mt-1 text-sm text-red-600">{{ adjustForm.errors.counted }}</p></div>
            <div><label class="label" for="a-reason">Raison</label><input id="a-reason" v-model="adjustForm.reason" class="input" list="adjust-reasons" /><datalist id="adjust-reasons"><option>Inventaire</option><option>Casse</option><option>Perte</option><option>Vol</option><option>Retour fournisseur</option></datalist><p v-if="adjustForm.errors.reason" class="mt-1 text-sm text-red-600">{{ adjustForm.errors.reason }}</p></div>
            <p class="text-xs text-slate-500 sm:col-span-2">L'écart est enregistré comme mouvement de correction, avec votre nom, dans l'historique (non modifiable).</p>
        </div>
        <div v-else class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="t-store">Vers</label><select id="t-store" v-model="transferForm.to_store_id" class="input"><option v-for="s in stores" :key="s.id" :value="s.id">{{ s.name }}</option></select></div>
            <div><label class="label" for="t-qty">Quantité</label><input id="t-qty" v-model="transferForm.quantity" inputmode="decimal" class="input" /><p v-if="transferForm.errors.quantity" class="mt-1 text-sm text-red-600">{{ transferForm.errors.quantity }}</p></div>
            <div class="sm:col-span-2"><label class="label" for="t-notes">Note</label><input id="t-notes" v-model="transferForm.notes" class="input" /></div>
        </div>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="action = null">Annuler</button>
            <button type="button" class="btn-primary" :disabled="adjustForm.processing || transferForm.processing" @click="submitAction">Enregistrer</button>
        </div>
    </Modal>
</template>
