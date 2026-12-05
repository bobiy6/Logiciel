<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ContactRound, Download, Mail, Phone, Plus, Search, Upload } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Avatar from '../../../Components/Avatar.vue';
import Badge from '../../../Components/Badge.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { useAuth } from '../../../Composables/useAuth';

const props = defineProps({ customers: { type: Object, required: true }, filters: { type: Object, required: true } });
const { can } = useAuth();
const search = ref(props.filters.search ?? '');
let timer;
watch(search, (v) => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('customers.index'), { search: v || undefined }, { preserveState: true, replace: true }), 300);
});
</script>

<template>
    <Head title="Clients" />
    <PageHeader title="Clients" subtitle="Particuliers et entreprises, avec leurs appareils et leurs réparations." :icon="ContactRound">
        <Link v-if="can('customers.create')" :href="route('customers.import')" class="btn-secondary"><Upload class="h-4 w-4" /> Importer</Link>
        <a v-if="can('customers.export')" :href="route('customers.export')" class="btn-secondary"><Download class="h-4 w-4" /> Exporter</a>
        <Link v-if="can('customers.create')" :href="route('customers.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau client</Link>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative w-full sm:max-w-md">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="search" type="search" placeholder="Nom, société, e-mail ou téléphone…" class="input pl-9" aria-label="Rechercher" autofocus />
            </div>
            <span class="text-sm text-slate-500">{{ customers.total }} client(s)</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Client</th><th class="px-6 py-3">Contact</th><th class="px-6 py-3">Ville</th><th class="px-6 py-3 text-center">Appareils</th><th class="px-6 py-3 text-center">Réparations</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="c in customers.data" :key="c.id" class="cursor-pointer transition hover:bg-slate-50/70" @click="router.visit(route('customers.show', c.id))">
                        <td class="px-6 py-3.5">
                            <div class="flex items-center gap-3">
                                <Avatar :name="c.display_name" />
                                <div class="min-w-0">
                                    <Link :href="route('customers.show', c.id)" class="font-medium text-slate-900 hover:text-brand-700" @click.stop>{{ c.display_name }}</Link>
                                    <div v-if="c.type === 'company'" class="mt-0.5"><Badge color="sky">Entreprise</Badge></div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-3.5 text-slate-600">
                            <div v-if="c.phone || c.mobile" class="flex items-center gap-1.5"><Phone class="h-3.5 w-3.5 text-slate-400" />{{ c.phone || c.mobile }}</div>
                            <div v-if="c.email" class="flex items-center gap-1.5"><Mail class="h-3.5 w-3.5 text-slate-400" />{{ c.email }}</div>
                        </td>
                        <td class="px-6 py-3.5 text-slate-600">{{ c.city || '—' }}</td>
                        <td class="px-6 py-3.5 text-center text-slate-600">{{ c.devices_count }}</td>
                        <td class="px-6 py-3.5 text-center">
                            <span class="text-slate-600">{{ c.tickets_count }}</span>
                            <Badge v-if="c.open_tickets_count" color="brand" class="ml-1.5">{{ c.open_tickets_count }} en cours</Badge>
                        </td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!customers.data.length" :icon="ContactRound" :title="filters.search ? 'Aucun client trouvé' : 'Aucun client pour le moment'" :text="filters.search ? 'Essayez un autre nom ou numéro.' : 'Créez un client ou importez votre fichier existant.'">
                <Link v-if="can('customers.create') && !filters.search" :href="route('customers.import')" class="btn-secondary"><Upload class="h-4 w-4" /> Importer un fichier</Link>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="customers.links" />
</template>
