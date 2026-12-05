<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, ClipboardList, PackageCheck, ShoppingCart } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { qty } from '../../../Composables/inventory';

const props = defineProps({ items: Array });
const rows = props.items.map((i) => ({ ...i, keep: true, qty: i.quantity }));
const form = useForm({ items: [] });
const groups = computed(() => {
    const g = {};
    rows.forEach((r) => (g[r.supplier ?? 'Sans fournisseur'] ??= []).push(r));
    return g;
});
const chosen = computed(() => rows.filter((r) => r.keep && Number(r.qty) > 0 && r.supplier_id));
function submit() {
    form.items = chosen.value.map((r) => ({ product_id: r.product_id, quantity: r.qty }));
    form.post(route('purchases.suggestions.store'));
}
</script>

<template>
    <Head title="À commander" />
    <Link :href="route('purchases.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Commandes</Link>
    <PageHeader title="À commander" subtitle="Articles sous le stock minimum et pièces attendues par des tickets, déduction faite de ce qui est déjà commandé." :icon="ClipboardList">
        <button v-if="rows.length" type="button" class="btn-primary" :disabled="!chosen.length || form.processing" @click="submit"><ShoppingCart class="h-4 w-4" /> Préparer {{ chosen.length }} ligne(s)</button>
    </PageHeader>

    <div v-if="!rows.length" class="card">
        <EmptyState :icon="PackageCheck" title="Rien à commander" text="Aucun article sous son seuil d'alerte et aucune pièce attendue. Définissez un stock minimum sur vos articles pour recevoir des suggestions." />
    </div>

    <div v-for="(list, supplier) in groups" :key="supplier" class="card mb-6 overflow-hidden">
        <div class="card-header"><h2 class="card-title">{{ supplier }}</h2><span v-if="!list[0].supplier_id" class="text-xs text-amber-700">Associez un fournisseur à ces articles dans le catalogue pour les commander.</span></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="w-10 px-4 py-2"></th><th class="px-4 py-2">Article</th><th class="px-4 py-2 text-right">Disponible</th><th class="px-4 py-2 text-right">Minimum</th><th class="px-4 py-2 text-right">Pour tickets</th><th class="px-4 py-2 text-right">Déjà commandé</th><th class="w-28 px-4 py-2 text-right">À commander</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="r in list" :key="r.product_id" :class="{ 'opacity-50': !r.keep }">
                        <td class="px-4 py-2"><input v-model="r.keep" type="checkbox" class="rounded border-slate-300 text-brand-600" :disabled="!r.supplier_id" :aria-label="`Commander ${r.name}`" /></td>
                        <td class="px-4 py-2"><Link :href="route('stock.show', r.product_id)" class="font-medium text-slate-900 hover:text-brand-700">{{ r.name }}</Link><div class="text-xs text-slate-500">{{ r.sku }}</div></td>
                        <td class="px-4 py-2 text-right tabular-nums" :class="r.available <= 0 ? 'text-red-600' : ''">{{ qty(r.available) }}</td>
                        <td class="px-4 py-2 text-right text-slate-500 tabular-nums">{{ r.min_quantity !== null ? qty(r.min_quantity) : '—' }}</td>
                        <td class="px-4 py-2 text-right tabular-nums" :class="r.awaiting ? 'font-semibold text-orange-600' : 'text-slate-400'">{{ r.awaiting ? qty(r.awaiting) : '—' }}</td>
                        <td class="px-4 py-2 text-right text-slate-500 tabular-nums">{{ r.on_order ? qty(r.on_order) : '—' }}</td>
                        <td class="px-4 py-2"><input v-model="r.qty" inputmode="decimal" class="input text-right" :disabled="!r.keep || !r.supplier_id" :aria-label="`Quantité ${r.name}`" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    <p v-if="rows.length" class="text-sm text-slate-500">Une commande brouillon est préparée par fournisseur (ou complétée si un brouillon existe déjà). Vous pourrez la relire avant de l'envoyer.</p>
</template>
