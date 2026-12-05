<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { Eye, Lock, Pencil, Plus, ShieldCheck, Trash2, Users } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Badge from '../../../Components/Badge.vue';
import { useAuth } from '../../../Composables/useAuth';

defineProps({ roles: { type: Array, required: true }, totalPermissions: { type: Number, required: true } });
const { can } = useAuth();

function remove(role) {
    if (confirm(`Supprimer le grade « ${role.label} » ?`)) router.delete(route('roles.destroy', role.id));
}
</script>

<template>
    <Head title="Grades et permissions" />
    <PageHeader title="Grades et permissions" subtitle="Chaque grade est un ensemble de droits fins par module." :icon="ShieldCheck">
        <Link v-if="can('roles.create')" :href="route('roles.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau grade</Link>
    </PageHeader>
    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <article v-for="r in roles" :key="r.id" class="card flex flex-col">
            <div class="flex-1 p-6">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl" :class="r.is_system ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600'">
                        <component :is="r.is_system ? Lock : ShieldCheck" class="h-5 w-5" />
                    </div>
                    <Badge v-if="r.is_system" color="brand">Protégé</Badge>
                </div>
                <h2 class="mt-4 text-lg font-semibold text-slate-900">{{ r.label }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ r.description || '—' }}</p>
                <div class="mt-5">
                    <div class="mb-1.5 flex justify-between text-xs font-medium text-slate-500">
                        <span>Droits accordés</span><span>{{ r.is_system ? totalPermissions : r.permissions_count }} / {{ totalPermissions }}</span>
                    </div>
                    <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                        <div class="h-full rounded-full bg-gradient-to-r from-brand-500 to-brand-600" :style="{ width: `${Math.round(((r.is_system ? totalPermissions : r.permissions_count) / totalPermissions) * 100)}%` }" />
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-between border-t border-slate-100 px-4 py-3">
                <span class="flex items-center gap-1.5 px-2 text-sm text-slate-500"><Users class="h-4 w-4" />{{ r.users_count }} utilisateur(s)</span>
                <span class="flex gap-1">
                    <button v-if="can('roles.delete') && !r.is_system" type="button" class="btn-icon hover:bg-red-50 hover:text-red-600" title="Supprimer" aria-label="Supprimer" @click="remove(r)"><Trash2 class="h-4 w-4" /></button>
                    <Link :href="route('roles.edit', r.id)" class="btn text-brand-700 hover:bg-brand-50">
                        <component :is="r.is_system || !can('roles.update') ? Eye : Pencil" class="h-4 w-4" />{{ r.is_system || !can('roles.update') ? 'Voir' : 'Modifier' }}
                    </Link>
                </span>
            </div>
        </article>
    </div>
</template>
