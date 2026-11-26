<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import StatusBadge from '../../../Components/StatusBadge.vue';
import { useAuth } from '../../../Composables/useAuth';

defineProps({ stores: { type: Array, required: true } });
const { can } = useAuth();

function archive(store) {
    if (confirm(`Archiver le magasin « ${store.name} » ? Ses documents restent conservés.`)) {
        router.delete(route('stores.destroy', store.id));
    }
}
</script>

<template>
    <Head title="Magasins" />
    <PageHeader title="Magasins" subtitle="Le pays d'un magasin détermine les règles légales et comptables appliquées.">
        <Link v-if="can('stores.create')" :href="route('stores.create')" class="btn-primary">Nouveau magasin</Link>
    </PageHeader>
    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="table-head"><tr><th class="px-4 py-3">Code</th><th class="px-4 py-3">Nom</th><th class="px-4 py-3">Pays</th><th class="px-4 py-3">Ville</th><th class="px-4 py-3">TVA</th><th class="px-4 py-3">Statut</th><th class="px-4 py-3" /></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="s in stores" :key="s.id" :class="{ 'opacity-60': s.deleted_at }">
                    <td class="px-4 py-3 font-mono">{{ s.code }}</td>
                    <td class="px-4 py-3 font-medium">{{ s.name }}</td>
                    <td class="px-4 py-3">{{ s.country_code === 'BE' ? '🇧🇪 Belgique' : s.country_code === 'FR' ? '🇫🇷 France' : s.country_code }}</td>
                    <td class="px-4 py-3">{{ s.city }}</td>
                    <td class="px-4 py-3 font-mono text-xs">{{ s.vat_number ?? '—' }}</td>
                    <td class="px-4 py-3"><StatusBadge :active="s.is_active && !s.deleted_at" :off="s.deleted_at ? 'Archivé' : 'Inactif'" /></td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">
                        <template v-if="!s.deleted_at">
                            <Link v-if="can('stores.update')" :href="route('stores.edit', s.id)" class="text-brand-600 hover:underline">Modifier</Link>
                            <button v-if="can('stores.delete')" type="button" class="ml-4 text-red-600 hover:underline" @click="archive(s)">Archiver</button>
                        </template>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
