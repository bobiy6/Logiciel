<script setup>
import { reactive, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Package, Pencil, Plus, Search, Tags, Trash2 } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Modal from '../../../Components/Modal.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import Toggle from '../../../Components/Toggle.vue';
import { useAuth } from '../../../Composables/useAuth';
import { duration, money } from '../../../Composables/format';

const props = defineProps({ prices: Object, filters: Object, brands: Array, deviceTypes: Object, vatRates: Array });
const { can } = useAuth();
const f = reactive({ search: props.filters.search ?? '', brand: props.filters.brand ?? '' });
let t;
const apply = () => router.get(route('repair-prices.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
watch(() => f.search, () => { clearTimeout(t); t = setTimeout(apply, 300); });
watch(() => f.brand, apply);

const editing = ref(null);
const form = useForm({ device_type: '', brand: '', model: '', label: '', price: '', vat_code: 'standard', duration_minutes: '', product_id: null, is_active: true });
function open(p = null) {
    editing.value = p ?? {};
    form.clearErrors();
    Object.assign(form, {
        device_type: p?.device_type ?? '', brand: p?.brand ?? f.brand ?? '', model: p?.model ?? '', label: p?.label ?? '', price: p?.price ?? '',
        vat_code: p?.vat_code ?? 'standard', duration_minutes: p?.duration_minutes ?? '', product_id: p?.product_id ?? null, is_active: p?.is_active ?? true,
    });
}
function save() {
    const opts = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    form.transform((d) => ({ ...d, device_type: d.device_type || null, duration_minutes: d.duration_minutes || null }));
    editing.value?.id ? form.put(route('repair-prices.update', editing.value.id), opts) : form.post(route('repair-prices.store'), opts);
}
function destroy(p) {
    if (window.confirm(`Supprimer le tarif « ${p.label} » ?`)) router.delete(route('repair-prices.destroy', p.id), { preserveScroll: true });
}
</script>

<template>
    <Head title="Grille de tarifs" />
    <PageHeader title="Grille de tarifs par modèle" subtitle="Ex. « Remplacement écran — iPhone 13 = 129 € ». Depuis un ticket, le devis se crée en un clic." :icon="Tags">
        <Link :href="route('products.index')" class="btn-secondary"><Package class="h-4 w-4" /> Catalogue</Link>
        <button v-if="can('products.create')" type="button" class="btn-primary" @click="open()"><Plus class="h-4 w-4" /> Nouveau tarif</button>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-[1fr_auto]">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" type="search" class="input pl-9" placeholder="Modèle ou réparation…" aria-label="Rechercher" />
            </div>
            <select v-model="f.brand" class="input md:w-52" aria-label="Marque"><option value="">Toutes les marques</option><option v-for="b in brands" :key="b" :value="b">{{ b }}</option></select>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Marque / modèle</th><th class="px-6 py-3">Réparation</th><th class="px-6 py-3">Durée</th><th class="px-6 py-3">Pièce associée</th><th class="px-6 py-3 text-right">Prix TVAC</th><th class="px-6 py-3"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="p in prices.data" :key="p.id" class="hover:bg-slate-50/70" :class="{ 'opacity-50': !p.is_active }">
                        <td class="px-6 py-3"><span class="font-medium text-slate-900">{{ p.brand }}</span> <span class="text-slate-600">{{ p.model || 'tous modèles' }}</span><div v-if="p.device_type" class="text-xs text-slate-400">{{ deviceTypes[p.device_type] }}</div></td>
                        <td class="px-6 py-3 text-slate-700">{{ p.label }}</td>
                        <td class="px-6 py-3 text-slate-500">{{ p.duration_minutes ? duration(p.duration_minutes) : '—' }}</td>
                        <td class="px-6 py-3 text-slate-500">{{ p.product?.name || '—' }}</td>
                        <td class="px-6 py-3 text-right font-semibold tabular-nums">{{ money(p.price) }}</td>
                        <td class="px-6 py-3 text-right whitespace-nowrap">
                            <button v-if="can('products.update')" type="button" class="btn-icon" aria-label="Modifier" @click="open(p)"><Pencil class="h-4 w-4" /></button>
                            <button v-if="can('products.delete')" type="button" class="btn-icon hover:text-red-600" aria-label="Supprimer" @click="destroy(p)"><Trash2 class="h-4 w-4" /></button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!prices.data.length" :icon="Tags" title="Grille vide" text="Ajoutez vos tarifs les plus courants : écran, batterie, connecteur de charge…">
                <button v-if="can('products.create')" type="button" class="btn-primary" @click="open()"><Plus class="h-4 w-4" /> Nouveau tarif</button>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="prices.links" />

    <Modal :show="!!editing" :title="editing?.id ? 'Modifier le tarif' : 'Nouveau tarif'" max-width="max-w-2xl" @close="editing = null">
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="r-brand">Marque</label><input id="r-brand" v-model="form.brand" list="brands" class="input" placeholder="Apple" /><datalist id="brands"><option v-for="b in brands" :key="b" :value="b" /></datalist><p v-if="form.errors.brand" class="mt-1 text-sm text-red-600">{{ form.errors.brand }}</p></div>
            <div><label class="label" for="r-model">Modèle</label><input id="r-model" v-model="form.model" class="input" placeholder="iPhone 13 (vide = tous)" /></div>
            <div class="sm:col-span-2"><label class="label" for="r-label">Réparation</label><input id="r-label" v-model="form.label" class="input" placeholder="Remplacement écran" /><p v-if="form.errors.label" class="mt-1 text-sm text-red-600">{{ form.errors.label }}</p></div>
            <div><label class="label" for="r-price">Prix TVAC</label><input id="r-price" v-model="form.price" inputmode="decimal" class="input" /><p v-if="form.errors.price" class="mt-1 text-sm text-red-600">{{ form.errors.price }}</p></div>
            <div><label class="label" for="r-vat">TVA</label><select id="r-vat" v-model="form.vat_code" class="input"><option v-for="r in vatRates" :key="r.code" :value="r.code">{{ r.rate }} % — {{ r.label }}</option></select></div>
            <div><label class="label" for="r-type">Type d'appareil</label><select id="r-type" v-model="form.device_type" class="input"><option value="">Tous</option><option v-for="(l, k) in deviceTypes" :key="k" :value="k">{{ l }}</option></select></div>
            <div><label class="label" for="r-duration">Durée estimée (minutes)</label><input id="r-duration" v-model="form.duration_minutes" type="number" min="0" class="input" /></div>
            <div class="sm:col-span-2"><Toggle v-model="form.is_active" label="Tarif actif" /></div>
        </div>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="editing = null">Annuler</button>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save">Enregistrer</button>
        </div>
    </Modal>
</template>
