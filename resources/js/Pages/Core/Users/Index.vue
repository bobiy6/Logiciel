<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import StatusBadge from '../../../Components/StatusBadge.vue';
import { formatDateTime, useAuth } from '../../../Composables/useAuth';

const props = defineProps({ users: { type: Object, required: true }, filters: { type: Object, required: true } });
const { auth, can } = useAuth();
const search = ref(props.filters.search ?? '');

let timer;
watch(search, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('users.index'), { search: value || undefined }, { preserveState: true, replace: true }), 300);
});

function remove(user) {
    if (confirm(`Supprimer l'utilisateur ${user.name} ? Son historique reste conservé dans le journal d'audit.`)) {
        router.delete(route('users.destroy', user.id));
    }
}
</script>

<template>
    <Head title="Utilisateurs" />
    <PageHeader title="Utilisateurs" subtitle="Personnel ayant accès au logiciel.">
        <a v-if="can('users.export')" :href="route('users.export')" class="btn-secondary">Exporter (CSV)</a>
        <Link v-if="can('users.create')" :href="route('users.create')" class="btn-primary">Nouvel utilisateur</Link>
    </PageHeader>

    <input v-model="search" type="search" placeholder="Rechercher un nom ou un e-mail…" class="input mb-4 max-w-md" aria-label="Rechercher" />

    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="table-head"><tr><th class="px-4 py-3">Nom</th><th class="px-4 py-3">Grades</th><th class="px-4 py-3">Magasins</th><th class="px-4 py-3">Dernière connexion</th><th class="px-4 py-3">Statut</th><th class="px-4 py-3" /></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <tr v-for="u in users.data" :key="u.id">
                    <td class="px-4 py-3"><div class="font-medium">{{ u.name }}</div><div class="text-xs text-slate-500">{{ u.email }}</div></td>
                    <td class="px-4 py-3">{{ u.roles.join(', ') }}</td>
                    <td class="px-4 py-3">{{ u.stores.join(', ') || '—' }}</td>
                    <td class="px-4 py-3">{{ formatDateTime(u.last_login_at) }}</td>
                    <td class="px-4 py-3"><StatusBadge :active="u.is_active" /></td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">
                        <Link v-if="can('users.update')" :href="route('users.edit', u.id)" class="text-brand-600 hover:underline">Modifier</Link>
                        <button v-if="can('users.delete') && u.id !== auth.user.id" type="button" class="ml-4 text-red-600 hover:underline" @click="remove(u)">Supprimer</button>
                    </td>
                </tr>
                <tr v-if="!users.data.length"><td colspan="6" class="px-4 py-8 text-center text-slate-500">Aucun utilisateur.</td></tr>
            </tbody>
        </table>
    </div>
    <Pagination :links="users.links" />
</template>
