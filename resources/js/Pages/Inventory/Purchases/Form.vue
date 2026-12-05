<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Plus, Send, ShoppingCart, Trash2 } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import ProductPicker from '../../../Components/ProductPicker.vue';
import { money } from '../../../Composables/format';

const props = defineProps({ order: Object, suppliers: Array, preset: Object });
const form = useForm({
    supplier_id: props.order?.supplier_id ?? props.preset?.supplier_id ?? props.suppliers[0]?.id ?? '',
    expected_at: props.order?.expected_at ?? '',
    supplier_reference: props.order?.supplier_reference ?? '',
    notes: props.order?.notes ?? '',
    lines: props.order?.lines?.map((l) => ({ ...l })) ?? [],
    order: false,
});
const picker = ref(false);
function pick(p) {
    const existing = form.lines.find((l) => l.product_id === p.id);
    if (existing) existing.quantity = Number(existing.quantity) + 1;
    else form.lines.push({ id: null, product_id: p.id, product: { id: p.id, name: p.name, sku: p.sku }, description: p.name, supplier_sku: '', quantity: 1, unit_cost: p.cost_price ?? '' });
    picker.value = false;
}
const total = computed(() => form.lines.reduce((s, l) => s + Number(l.quantity || 0) * Number(l.unit_cost || 0), 0));
function save(send = false) {
    form.order = send;
    props.order ? form.put(route('purchases.update', props.order.id)) : form.post(route('purchases.store'));
}
const lineError = (i, field) => form.errors[`lines.${i}.${field}`];
</script>

<template>
    <Head :title="order ? `Commande ${order.number}` : 'Nouvelle commande'" />
    <Link :href="order ? route('purchases.show', order.id) : route('purchases.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Retour</Link>
    <PageHeader :title="order ? `Modifier ${order.number}` : 'Nouvelle commande fournisseur'" subtitle="Les prix sont des prix d'achat HTVA, jamais visibles par vos clients." :icon="ShoppingCart" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card overflow-hidden lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Articles</h2>
                <button type="button" class="btn-secondary" @click="picker = true"><Plus class="h-4 w-4" /> Ajouter un article</button>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="table-head"><tr><th class="px-4 py-2">Article</th><th class="px-4 py-2">Réf. fournisseur</th><th class="w-24 px-4 py-2 text-right">Qté</th><th class="w-32 px-4 py-2 text-right">Prix unit. HTVA</th><th class="px-4 py-2 text-right">Total</th><th class="w-10"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="(l, i) in form.lines" :key="i">
                            <td class="px-4 py-2"><input v-model="l.description" class="input" :aria-label="`Désignation ligne ${i + 1}`" /><div class="mt-1 text-xs text-slate-400">{{ l.product?.sku }}</div><p v-if="lineError(i, 'product_id')" class="text-xs text-red-600">{{ lineError(i, 'product_id') }}</p></td>
                            <td class="px-4 py-2"><input v-model="l.supplier_sku" class="input" :aria-label="`Référence fournisseur ligne ${i + 1}`" /></td>
                            <td class="px-4 py-2"><input v-model="l.quantity" inputmode="decimal" class="input text-right" :aria-label="`Quantité ligne ${i + 1}`" /><p v-if="lineError(i, 'quantity')" class="text-xs text-red-600">{{ lineError(i, 'quantity') }}</p></td>
                            <td class="px-4 py-2"><input v-model="l.unit_cost" inputmode="decimal" class="input text-right" :aria-label="`Prix ligne ${i + 1}`" /></td>
                            <td class="px-4 py-2 text-right font-medium whitespace-nowrap tabular-nums">{{ money(Number(l.quantity || 0) * Number(l.unit_cost || 0)) }}</td>
                            <td class="px-2"><button type="button" class="btn-icon hover:text-red-600" aria-label="Retirer la ligne" @click="form.lines.splice(i, 1)"><Trash2 class="h-4 w-4" /></button></td>
                        </tr>
                        <tr v-if="!form.lines.length"><td colspan="6" class="px-4 py-10 text-center text-slate-500">Aucun article. Ajoutez-en depuis le catalogue (la douchette fonctionne dans la recherche).</td></tr>
                    </tbody>
                    <tfoot v-if="form.lines.length"><tr class="border-t border-slate-200"><td colspan="4" class="px-4 py-3 text-right font-semibold">Total HTVA</td><td class="px-4 py-3 text-right text-base font-bold tabular-nums">{{ money(total) }}</td><td></td></tr></tfoot>
                </table>
            </div>
        </div>

        <aside class="space-y-6">
            <div class="card space-y-4 p-5">
                <div><label class="label" for="o-sup">Fournisseur</label><select id="o-sup" v-model="form.supplier_id" class="input"><option v-for="s in suppliers" :key="s.id" :value="s.id">{{ s.name }}</option></select><p v-if="form.errors.supplier_id" class="mt-1 text-sm text-red-600">{{ form.errors.supplier_id }}</p><p v-if="!suppliers.length" class="mt-1 text-sm"><Link :href="route('suppliers.index')" class="link">Ajouter un fournisseur</Link></p></div>
                <div><label class="label" for="o-exp">Livraison prévue</label><input id="o-exp" v-model="form.expected_at" type="date" class="input" /><p class="mt-1 text-xs text-slate-500">Vide : calculée avec le délai habituel du fournisseur à l'envoi.</p></div>
                <div><label class="label" for="o-ref">Référence fournisseur</label><input id="o-ref" v-model="form.supplier_reference" class="input" placeholder="N° de commande chez le fournisseur" /></div>
                <div><label class="label" for="o-notes">Notes</label><textarea id="o-notes" v-model="form.notes" rows="3" class="input" /></div>
            </div>
            <div class="flex flex-col gap-2">
                <button type="button" class="btn-primary justify-center" :disabled="form.processing || !form.lines.length" @click="save(true)"><Send class="h-4 w-4" /> Enregistrer et marquer envoyée</button>
                <button type="button" class="btn-secondary justify-center" :disabled="form.processing" @click="save(false)">Enregistrer en brouillon</button>
            </div>
        </aside>
    </div>

    <ProductPicker :show="picker" stock-only title="Ajouter un article à la commande" @close="picker = false" @pick="pick" />
</template>
