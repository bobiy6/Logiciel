<script setup>
import { Head } from '@inertiajs/vue3';
import PageHeader from '../Components/PageHeader.vue';
import { formatDateTime, useAuth } from '../Composables/useAuth';

defineProps({ stats: { type: Object, required: true }, recentActivity: { type: Array, default: () => [] } });
const { auth } = useAuth();
</script>

<template>
    <Head title="Tableau de bord" />
    <PageHeader :title="`Bonjour ${auth.user.name}`" :subtitle="auth.current_store ? `Magasin : ${auth.current_store.name}` : null" />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card p-5"><div class="text-sm text-slate-500">Magasins actifs</div><div class="mt-1 text-3xl font-semibold">{{ stats.stores }}</div></div>
        <div class="card p-5"><div class="text-sm text-slate-500">Utilisateurs actifs</div><div class="mt-1 text-3xl font-semibold">{{ stats.users }}</div></div>
        <div class="card p-5 sm:col-span-2">
            <div class="text-sm text-slate-500">Prochainement</div>
            <div class="mt-1 text-sm text-slate-700">Tickets, clients et portail client arrivent avec la phase 2 (atelier).</div>
        </div>
    </div>

    <div v-if="recentActivity.length" class="card mt-6">
        <div class="border-b border-slate-200 px-5 py-4 font-semibold">Activité récente</div>
        <ul class="divide-y divide-slate-100">
            <li v-for="a in recentActivity" :key="a.id" class="flex flex-col gap-1 px-5 py-3 text-sm sm:flex-row sm:justify-between">
                <span><span class="font-medium">{{ a.user_name ?? 'Système' }}</span> · <code class="text-xs text-slate-500">{{ a.action }}</code> · {{ a.subject_label }}</span>
                <span class="text-slate-500">{{ formatDateTime(a.created_at) }}</span>
            </li>
        </ul>
    </div>
</template>
