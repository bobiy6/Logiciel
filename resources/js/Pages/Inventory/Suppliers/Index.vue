<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { Plus, Search, Truck } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Badge from '../../../Components/Badge.vue';
import Modal from '../../../Components/Modal.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import SupplierFields from '../../../Components/SupplierFields.vue';
import { useAuth } from '../../../Composables/useAuth';

const props = defineProps({ suppliers: Object, filters: Object });
const { can } = useAuth();
const search = ref(props.filters.search ?? '');
let t;
watch(search, (v) => { clearTimeout(t); t = setTimeout(() => router.get(route('suppliers.index'), v ? { search: v } : {}, { preserveState: true, replace: true }), 300); });

const country = usePage().props.auth?.current_store?.country_code ?? 'BE';
const creating = ref(false);
const form = useForm({ name: '', contact_name: '', email: '', phone: '', website: '', vat_number: '', street: '', postal_code: '', city: '', country_code: country, customer_account: '', payment_terms_days: '', lead_time_days: 2, notes: '', is_active: true });
const save = () => form.post(route('suppliers.store'), { onSuccess: () => { creating.value = false; form.reset(); } });
</script>

<template>
    <Head title="Fournisseurs" />
    <PageHeader title="Fournisseurs" subtitle="Grossistes et distributeurs de pièces : coordonnées, délais, historique des commandes." :icon="Truck">
        <button v-if="can('suppliers.create')" type="button" class="btn-primary" @click="creating = true"><Plus class="h-4 w-4" /> Nouveau fournisseur</button>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="border-b border-slate-100 p-4">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="search" type="search" class="input pl-9" placeholder="Nom, contact, e-mail…" aria-label="Rechercher" />
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Fournisseur</th><th class="px-6 py-3">Contact</th><th class="px-6 py-3 text-right">Délai</th><th class="px-6 py-3 text-right">Articles</th><th class="px-6 py-3 text-right">Commandes en cours</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="s in suppliers.data" :key="s.id" class="hover:bg-slate-50/70" :class="{ 'opacity-50': !s.is_active }">
                        <td class="px-6 py-3"><Link :href="route('suppliers.show', s.id)" class="font-medium text-slate-900 hover:text-brand-700">{{ s.name }}</Link><div class="text-xs text-slate-500">{{ s.city || s.website || '' }}</div></td>
                        <td class="px-6 py-3 text-slate-600">{{ s.contact_name || '—' }}<div class="text-xs text-slate-500">{{ [s.phone, s.email].filter(Boolean).join(' · ') }}</div></td>
                        <td class="px-6 py-3 text-right text-slate-600">{{ s.lead_time_days != null ? `${s.lead_time_days} j` : '—' }}</td>
                        <td class="px-6 py-3 text-right tabular-nums">{{ s.products_count }}</td>
                        <td class="px-6 py-3 text-right"><Badge v-if="s.open_orders_count" color="sky">{{ s.open_orders_count }}</Badge><span v-else class="text-slate-400">—</span></td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!suppliers.data.length" :icon="Truck" title="Aucun fournisseur" text="Ajoutez vos fournisseurs de pièces pour préparer vos commandes en quelques clics.">
                <button v-if="can('suppliers.create')" type="button" class="btn-primary" @click="creating = true"><Plus class="h-4 w-4" /> Nouveau fournisseur</button>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="suppliers.links" />

    <Modal :show="creating" title="Nouveau fournisseur" max-width="max-w-2xl" @close="creating = false">
        <SupplierFields :form="form" />
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="creating = false">Annuler</button><button type="button" class="btn-primary" :disabled="form.processing" @click="save">Enregistrer</button></div>
    </Modal>
</template>
