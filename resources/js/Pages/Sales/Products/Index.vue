<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Download, Package, Pencil, Plus, Search, Tags, Trash2, Wrench } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Badge from '../../../Components/Badge.vue';
import Modal from '../../../Components/Modal.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import Toggle from '../../../Components/Toggle.vue';
import { useAuth } from '../../../Composables/useAuth';
import { money } from '../../../Composables/format';

const props = defineProps({ products: Object, filters: Object, types: Object, vatRates: Array, vatSchemes: Object, suppliers: { type: Array, default: () => [] }, canViewCost: Boolean });
const { can, feature } = useAuth();
const f = reactive({ search: props.filters.search ?? '', type: props.filters.type ?? '', inactive: props.filters.inactive ?? '' });
let t;
const apply = () => router.get(route('products.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
watch(() => f.search, () => { clearTimeout(t); t = setTimeout(apply, 300); });
watch(() => [f.type, f.inactive], apply);

const editing = ref(null);
const form = useForm({ type: 'goods', name: '', sku: '', barcode: '', description: '', category: '', brand: '', price: '', vat_code: 'standard', cost_price: '', is_active: true, track_stock: true, vat_scheme: 'normal', supplier_id: null, supplier_sku: '', points_credit: '', payable_with_points: false });
function open(p = null) {
    editing.value = p ?? {};
    form.clearErrors();
    Object.assign(form, {
        type: p?.type ?? 'goods', name: p?.name ?? '', sku: p?.sku ?? '', barcode: p?.barcode ?? '', description: p?.description ?? '',
        category: p?.category ?? '', brand: p?.brand ?? '', price: p?.price ?? '', vat_code: p?.vat_code ?? 'standard',
        cost_price: p?.cost_price ?? '', is_active: p?.is_active ?? true,
        track_stock: p?.track_stock ?? true, vat_scheme: p?.vat_scheme ?? 'normal', supplier_id: p?.supplier_id ?? null, supplier_sku: p?.supplier_sku ?? '',
        points_credit: p?.points_credit ?? '', payable_with_points: p?.payable_with_points ?? false,
    });
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    editing.value?.id ? form.put(route('products.update', editing.value.id), opts) : form.post(route('products.store'), opts);
}
function destroy(p) {
    if (window.confirm(`Retirer « ${p.name} » du catalogue ?`)) router.delete(route('products.destroy', p.id), { preserveScroll: true });
}
const stockLow = (p) => p.stock_min !== null && p.stock_min !== undefined && Number(p.stock_quantity ?? 0) - Number(p.stock_reserved ?? 0) <= Number(p.stock_min);
const rateOf = (code) => props.vatRates.find((r) => r.code === code)?.rate;
const margin = (p) => (p.cost_price && Number(p.price) ? Number(p.price) / (1 + Number(rateOf(p.vat_code) ?? 0) / 100) - Number(p.cost_price) : null);
</script>

<template>
    <Head title="Catalogue" />
    <PageHeader title="Catalogue" subtitle="Pièces, accessoires et main-d'œuvre, réutilisables dans les devis et les factures." :icon="Package">
        <Link :href="route('repair-prices.index')" class="btn-secondary"><Tags class="h-4 w-4" /> Grille de tarifs</Link>
        <a v-if="can('products.export')" :href="route('products.export')" class="btn-secondary"><Download class="h-4 w-4" /> Exporter</a>
        <button v-if="can('products.create')" type="button" class="btn-primary" @click="open()"><Plus class="h-4 w-4" /> Nouvel article</button>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-[1fr_auto_auto]">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" type="search" class="input pl-9" placeholder="Nom, référence, marque, code-barres…" aria-label="Rechercher" />
            </div>
            <select v-model="f.type" class="input md:w-52" aria-label="Type"><option value="">Tous les types</option><option v-for="(label, k) in types" :key="k" :value="k">{{ label }}</option></select>
            <label class="flex items-center gap-2 text-sm text-slate-600"><input v-model="f.inactive" type="checkbox" true-value="1" false-value="" class="rounded border-slate-300 text-brand-600" /> Inclure les inactifs</label>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Article</th><th class="px-6 py-3">Catégorie</th><th v-if="feature('stock')" class="px-6 py-3 text-right">Stock</th><th class="px-6 py-3 text-right">Prix TVAC</th><th v-if="canViewCost" class="px-6 py-3 text-right">Achat HTVA</th><th v-if="canViewCost" class="px-6 py-3 text-right">Marge HTVA</th><th class="px-6 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="p in products.data" :key="p.id" class="hover:bg-slate-50/70" :class="{ 'opacity-50': !p.is_active }">
                        <td class="px-6 py-3">
                            <div class="flex items-center gap-3">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" :class="p.type === 'service' ? 'bg-violet-50 text-violet-600' : 'bg-sky-50 text-sky-600'">
                                    <Wrench v-if="p.type === 'service'" class="h-4 w-4" /><Package v-else class="h-4 w-4" />
                                </div>
                                <div>
                                    <div class="font-medium text-slate-900">{{ p.name }}</div>
                                    <div class="text-xs text-slate-500">{{ [p.sku, p.brand, p.barcode].filter(Boolean).join(' · ') || types[p.type] }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-3 text-slate-600">{{ p.category || '—' }}<Badge v-if="p.vat_scheme === 'margin'" color="violet" class="ml-2">Occasion</Badge><Badge v-if="Number(p.points_credit)" color="violet" class="ml-2">Pack {{ Number(p.points_credit) }} pts</Badge><Badge v-if="p.payable_with_points" color="sky" class="ml-2">Payable en points</Badge></td>
                        <td v-if="feature('stock')" class="px-6 py-3 text-right tabular-nums">
                            <template v-if="p.type === 'goods' && p.track_stock">
                                <Link :href="route('stock.show', p.id)" class="font-semibold" :class="stockLow(p) ? 'text-amber-600' : 'text-slate-900'">{{ Number(p.stock_quantity ?? 0) }}</Link>
                                <div v-if="Number(p.stock_reserved)" class="text-xs text-slate-400">{{ Number(p.stock_reserved) }} réservé(s)</div>
                            </template>
                            <span v-else class="text-slate-300">—</span>
                        </td>
                        <td class="px-6 py-3 text-right font-semibold tabular-nums">{{ money(p.price) }}<div class="text-xs font-normal text-slate-400">TVA {{ rateOf(p.vat_code) }} %</div></td>
                        <td v-if="canViewCost" class="px-6 py-3 text-right text-slate-600 tabular-nums">{{ p.cost_price ? money(p.cost_price) : '—' }}</td>
                        <td v-if="canViewCost" class="px-6 py-3 text-right tabular-nums" :class="margin(p) > 0 ? 'text-emerald-700' : 'text-slate-400'">{{ margin(p) !== null ? money(margin(p)) : '—' }}</td>
                        <td class="px-6 py-3 text-right whitespace-nowrap">
                            <button v-if="can('products.update')" type="button" class="btn-icon" aria-label="Modifier" @click="open(p)"><Pencil class="h-4 w-4" /></button>
                            <button v-if="can('products.delete')" type="button" class="btn-icon hover:text-red-600" aria-label="Supprimer" @click="destroy(p)"><Trash2 class="h-4 w-4" /></button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!products.data.length" :icon="Package" title="Catalogue vide" text="Ajoutez vos pièces et votre main-d'œuvre pour les retrouver en un clic dans les devis et factures.">
                <button v-if="can('products.create')" type="button" class="btn-primary" @click="open()"><Plus class="h-4 w-4" /> Nouvel article</button>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="products.links" />

    <Modal :show="!!editing" :title="editing?.id ? 'Modifier l\'article' : 'Nouvel article'" max-width="max-w-2xl" @close="editing = null">
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <span class="label">Type</span>
                <div class="grid grid-cols-2 gap-2">
                    <label v-for="(label, k) in types" :key="k" class="flex cursor-pointer items-center justify-center rounded-lg px-3 py-2.5 text-sm font-medium ring-1 ring-slate-300 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-700 has-[:checked]:ring-2 has-[:checked]:ring-brand-500">
                        <input v-model="form.type" type="radio" :value="k" class="sr-only" />{{ label }}
                    </label>
                </div>
            </div>
            <div class="sm:col-span-2"><label class="label" for="p-name">Nom</label><input id="p-name" v-model="form.name" class="input" /><p v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</p></div>
            <div><label class="label" for="p-price">Prix de vente TVAC</label><input id="p-price" v-model="form.price" inputmode="decimal" class="input" /><p v-if="form.errors.price" class="mt-1 text-sm text-red-600">{{ form.errors.price }}</p></div>
            <div><label class="label" for="p-vat">TVA</label><select id="p-vat" v-model="form.vat_code" class="input"><option v-for="r in vatRates" :key="r.code" :value="r.code">{{ r.rate }} % — {{ r.label }}</option></select></div>
            <div v-if="canViewCost"><label class="label" for="p-cost">Prix d'achat HTVA</label><input id="p-cost" v-model="form.cost_price" inputmode="decimal" class="input" /><p class="mt-1 text-xs text-slate-500">Jamais visible par le client.</p></div>
            <div><label class="label" for="p-sku">Référence</label><input id="p-sku" v-model="form.sku" class="input" /><p v-if="form.errors.sku" class="mt-1 text-sm text-red-600">{{ form.errors.sku }}</p></div>
            <div><label class="label" for="p-barcode">Code-barres</label><input id="p-barcode" v-model="form.barcode" class="input" /></div>
            <div><label class="label" for="p-brand">Marque</label><input id="p-brand" v-model="form.brand" class="input" /></div>
            <div><label class="label" for="p-cat">Catégorie</label><input id="p-cat" v-model="form.category" class="input" placeholder="Écrans, batteries, accessoires…" /></div>
            <template v-if="form.type === 'goods'">
                <div v-if="suppliers.length"><label class="label" for="p-sup">Fournisseur habituel</label><select id="p-sup" v-model="form.supplier_id" class="input"><option :value="null">—</option><option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option></select></div>
                <div v-if="suppliers.length"><label class="label" for="p-ssku">Référence chez le fournisseur</label><input id="p-ssku" v-model="form.supplier_sku" class="input" /></div>
                <div class="sm:col-span-2"><label class="label" for="p-scheme">Régime de TVA</label><select id="p-scheme" v-model="form.vat_scheme" class="input"><option v-for="(label, k) in vatSchemes" :key="k" :value="k">{{ label }}</option></select><p v-if="form.vat_scheme === 'margin'" class="mt-1 text-xs text-slate-500">TVA calculée sur la marge (prix de vente − prix d'achat), non détaillée sur la facture.</p></div>
                <div v-if="feature('stock')" class="sm:col-span-2"><Toggle v-model="form.track_stock" label="Suivi en stock" description="Quantités par magasin, réservations pour les tickets, alertes de stock bas." /></div>
            </template>
            <template v-if="feature('points')">
                <div><label class="label" for="p-pts">Points crédités à la vente</label><input id="p-pts" v-model="form.points_credit" inputmode="decimal" class="input" placeholder="Pack de points uniquement" /><p class="mt-1 text-xs text-slate-500">Ex. 400 : le client reçoit 400 points quand la facture ou le ticket de caisse est émis.</p></div>
                <div class="flex items-end pb-2"><Toggle v-model="form.payable_with_points" label="Payable en points" description="Le client peut régler cet article avec ses points." /></div>
            </template>
            <div class="sm:col-span-2"><label class="label" for="p-desc">Description</label><textarea id="p-desc" v-model="form.description" rows="2" class="input" /></div>
            <div class="sm:col-span-2"><Toggle v-model="form.is_active" label="Article actif" description="Un article inactif n'est plus proposé dans les devis et factures." /></div>
        </div>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="editing = null">Annuler</button>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save">Enregistrer</button>
        </div>
    </Modal>
</template>
