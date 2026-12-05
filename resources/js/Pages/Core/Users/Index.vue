<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Download, Pencil, Search, Trash2, UserPlus, Users } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import StatusBadge from '../../../Components/StatusBadge.vue';
import Avatar from '../../../Components/Avatar.vue';
import Badge from '../../../Components/Badge.vue';
import EmptyState from '../../../Components/EmptyState.vue';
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
    <PageHeader title="Utilisateurs" subtitle="Personnel ayant accès au logiciel." :icon="Users">
        <a v-if="can('users.export')" :href="route('users.export')" class="btn-secondary"><Download class="h-4 w-4" /> Exporter</a>
        <Link v-if="can('users.create')" :href="route('users.create')" class="btn-primary"><UserPlus class="h-4 w-4" /> Nouvel utilisateur</Link>
    </PageHeader>

    <div class="card overflow-hidden">
        <div class="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="relative w-full sm:max-w-sm">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="search" type="search" placeholder="Rechercher un nom ou un e-mail…" class="input pl-9" aria-label="Rechercher" />
            </div>
            <span class="text-sm text-slate-500">{{ users.total ?? users.data.length }} utilisateur(s)</span>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head">
                    <tr><th class="px-6 py-3">Nom</th><th class="px-6 py-3">Grades</th><th class="px-6 py-3">Magasins</th><th class="px-6 py-3">Dernière connexion</th><th class="px-6 py-3">Statut</th><th class="px-6 py-3"><span class="sr-only">Actions</span></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="u in users.data" :key="u.id" class="transition hover:bg-slate-50/70">
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-3">
                                <Avatar :name="u.name" />
                                <div class="min-w-0">
                                    <div class="font-medium text-slate-900">{{ u.name }} <span v-if="u.id === auth.user.id" class="text-xs font-normal text-slate-400">(vous)</span></div>
                                    <div class="text-slate-500">{{ u.email }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-6 py-4"><div class="flex flex-wrap gap-1"><Badge v-for="r in u.roles" :key="r" :color="r === 'Manager' ? 'brand' : 'slate'">{{ r }}</Badge></div></td>
                        <td class="px-6 py-4 text-slate-600">{{ u.stores.join(', ') || '—' }}</td>
                        <td class="px-6 py-4 whitespace-nowrap text-slate-600">{{ formatDateTime(u.last_login_at) }}</td>
                        <td class="px-6 py-4"><StatusBadge :active="u.is_active" /></td>
                        <td class="px-6 py-4 text-right whitespace-nowrap">
                            <Link v-if="can('users.update')" :href="route('users.edit', u.id)" class="btn-icon" title="Modifier" aria-label="Modifier"><Pencil class="h-4 w-4" /></Link>
                            <button v-if="can('users.delete') && u.id !== auth.user.id" type="button" class="btn-icon hover:bg-red-50 hover:text-red-600" title="Supprimer" aria-label="Supprimer" @click="remove(u)"><Trash2 class="h-4 w-4" /></button>
                        </td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!users.data.length" :icon="Users" title="Aucun utilisateur trouvé" text="Modifiez votre recherche ou ajoutez un utilisateur." />
        </div>
    </div>
    <Pagination :links="users.links" />
</template>
