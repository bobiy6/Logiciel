<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeft, Globe, Mail, Pencil, Phone, Plus, Trash2, Truck } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Badge from '../../../Components/Badge.vue';
import Modal from '../../../Components/Modal.vue';
import SupplierFields from '../../../Components/SupplierFields.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date, money } from '../../../Composables/format';
import { orderStatuses } from '../../../Composables/inventory';

const props = defineProps({ supplier: Object, orders: Array, products: Array });
const { can } = useAuth();
const s = props.supplier;
const editing = ref(false);
const form = useForm(Object.fromEntries(['name', 'contact_name', 'email', 'phone', 'website', 'vat_number', 'street', 'postal_code', 'city', 'country_code', 'customer_account', 'payment_terms_days', 'lead_time_days', 'notes', 'is_active'].map((k) => [k, s[k] ?? (k === 'is_active' ? true : '')])));
const save = () => form.put(route('suppliers.update', s.id), { preserveScroll: true, onSuccess: () => (editing.value = false) });
function destroy() {
    if (window.confirm(`Supprimer le fournisseur « ${s.name} » ?`)) router.delete(route('suppliers.destroy', s.id));
}
</script>

<template>
    <Head :title="supplier.name" />
    <Link :href="route('suppliers.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Fournisseurs</Link>
    <PageHeader :title="supplier.name" :subtitle="supplier.contact_name ? `Contact : ${supplier.contact_name}` : null" :icon="Truck">
        <button v-if="can('suppliers.delete')" type="button" class="btn-secondary hover:text-red-600" @click="destroy"><Trash2 class="h-4 w-4" /> Supprimer</button>
        <button v-if="can('suppliers.update')" type="button" class="btn-secondary" @click="editing = true"><Pencil class="h-4 w-4" /> Modifier</button>
        <Link v-if="can('purchases.create')" :href="route('purchases.create', { supplier: supplier.id })" class="btn-primary"><Plus class="h-4 w-4" /> Nouvelle commande</Link>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card overflow-hidden">
                <div class="card-header"><h2 class="card-title">Commandes</h2></div>
                <table class="min-w-full text-sm">
                    <thead class="table-head"><tr><th class="px-4 py-2">Commande</th><th class="px-4 py-2">Statut</th><th class="px-4 py-2">Envoyée</th><th class="px-4 py-2">Prévue</th><th class="px-4 py-2 text-right">Total HTVA</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="o in orders" :key="o.id">
                            <td class="px-4 py-2"><Link :href="route('purchases.show', o.id)" class="font-mono font-medium text-slate-900 hover:text-brand-700">{{ o.number }}</Link></td>
                            <td class="px-4 py-2"><Badge :color="orderStatuses[o.status][0]">{{ orderStatuses[o.status][1] }}</Badge></td>
                            <td class="px-4 py-2 text-slate-600">{{ date(o.ordered_at) }}</td>
                            <td class="px-4 py-2" :class="o.late ? 'font-semibold text-red-600' : 'text-slate-600'">{{ date(o.expected_at) }}<AlertTriangle v-if="o.late" class="ml-1 inline h-3.5 w-3.5" /></td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ money(o.total_net) }}</td>
                        </tr>
                        <tr v-if="!orders.length"><td colspan="5" class="px-4 py-8 text-center text-slate-500">Aucune commande chez ce fournisseur.</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="card overflow-hidden">
                <div class="card-header"><h2 class="card-title">Articles fournis ({{ products.length }})</h2></div>
                <ul class="divide-y divide-slate-100 text-sm">
                    <li v-for="p in products" :key="p.id" class="flex justify-between gap-3 px-5 py-2"><Link :href="route('stock.show', p.id)" class="text-slate-900 hover:text-brand-700">{{ p.name }}</Link><span class="text-slate-500">{{ p.supplier_sku || p.sku || '' }}</span></li>
                    <li v-if="!products.length" class="px-5 py-6 text-center text-slate-500">Associez ce fournisseur à vos articles dans le catalogue.</li>
                </ul>
            </div>
        </div>
        <aside class="card h-fit space-y-3 p-5 text-sm">
            <h2 class="card-title">Coordonnées</h2>
            <div v-if="supplier.phone" class="flex items-center gap-2"><Phone class="h-4 w-4 text-slate-400" /><a :href="`tel:${supplier.phone}`" class="link">{{ supplier.phone }}</a></div>
            <div v-if="supplier.email" class="flex items-center gap-2"><Mail class="h-4 w-4 text-slate-400" /><a :href="`mailto:${supplier.email}`" class="link">{{ supplier.email }}</a></div>
            <div v-if="supplier.website" class="flex items-center gap-2"><Globe class="h-4 w-4 text-slate-400" /><a :href="supplier.website" target="_blank" rel="noopener" class="link truncate">{{ supplier.website }}</a></div>
            <div v-if="supplier.street" class="text-slate-600">{{ supplier.street }}<br />{{ supplier.postal_code }} {{ supplier.city }} ({{ supplier.country_code }})</div>
            <dl class="space-y-1 border-t border-slate-100 pt-3">
                <div class="flex justify-between"><dt class="text-slate-500">Notre n° client</dt><dd>{{ supplier.customer_account || '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">TVA</dt><dd>{{ supplier.vat_number || '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Délai de livraison</dt><dd>{{ supplier.lead_time_days != null ? `${supplier.lead_time_days} jour(s)` : '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Paiement</dt><dd>{{ supplier.payment_terms_days != null ? `${supplier.payment_terms_days} jour(s)` : '—' }}</dd></div>
            </dl>
            <p v-if="supplier.notes" class="rounded-lg bg-slate-50 p-3 whitespace-pre-line text-slate-600">{{ supplier.notes }}</p>
        </aside>
    </div>

    <Modal :show="editing" title="Modifier le fournisseur" max-width="max-w-2xl" @close="editing = false">
        <SupplierFields :form="form" />
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="editing = false">Annuler</button><button type="button" class="btn-primary" :disabled="form.processing" @click="save">Enregistrer</button></div>
    </Modal>
</template>
