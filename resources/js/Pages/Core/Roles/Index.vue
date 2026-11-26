<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import { useAuth } from '../../../Composables/useAuth';

defineProps({ roles: { type: Array, required: true }, totalPermissions: { type: Number, required: true } });
const { can } = useAuth();

function remove(role) {
    if (confirm(`Supprimer le grade « ${role.label} » ?`)) router.delete(route('roles.destroy', role.id));
}
</script>

<template>
    <Head title="Grades et permissions" />
    <PageHeader title="Grades et permissions" subtitle="Chaque grade est un ensemble de droits fins par module.">
        <Link v-if="can('roles.create')" :href="route('roles.create')" class="btn-primary">Nouveau grade</Link>
    </PageHeader>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div v-for="r in roles" :key="r.id" class="card flex flex-col p-5">
            <div class="flex items-start justify-between gap-2">
                <h2 class="font-semibold">{{ r.label }}</h2>
                <span v-if="r.is_system" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">Protégé</span>
            </div>
            <p class="mt-1 flex-1 text-sm text-slate-600">{{ r.description }}</p>
            <div class="mt-4 flex items-center justify-between text-sm">
                <span class="text-slate-500">{{ r.users_count }} utilisateur(s) · {{ r.permissions_count }}/{{ totalPermissions }} droits</span>
                <span class="flex gap-3">
                    <Link :href="route('roles.edit', r.id)" class="text-brand-600 hover:underline">{{ r.is_system || !can('roles.update') ? 'Voir' : 'Modifier' }}</Link>
                    <button v-if="can('roles.delete') && !r.is_system" type="button" class="text-red-600 hover:underline" @click="remove(r)">Supprimer</button>
                </span>
            </div>
        </div>
    </div>
</template>
