<script setup>
import { reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import { formatDateTime, useAuth } from '../../../Composables/useAuth';

const props = defineProps({ logs: { type: Object, required: true }, filters: { type: Object, required: true }, actions: { type: Array, required: true } });
const { can } = useAuth();
const filters = reactive({ action: props.filters.action ?? '', user: props.filters.user ?? '', from: props.filters.from ?? '', to: props.filters.to ?? '' });
const opened = ref(null);

const clean = () => Object.fromEntries(Object.entries(filters).filter(([, v]) => v));
const apply = () => router.get(route('audit.index'), clean(), { preserveState: true });
const exportUrl = () => route('audit.export', clean());
</script>

<template>
    <Head title="Journal d'audit" />
    <PageHeader title="Journal d'audit" subtitle="Historique non modifiable des actions sensibles. Chaque entrée est chaînée à la précédente.">
        <a v-if="can('audit.export')" :href="exportUrl()" class="btn-secondary">Exporter (CSV)</a>
    </PageHeader>

    <form class="card mb-4 grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="apply">
        <select v-model="filters.action" class="input" aria-label="Action">
            <option value="">Toutes les actions</option>
            <option v-for="a in actions" :key="a" :value="a">{{ a }}</option>
        </select>
        <input v-model="filters.user" class="input" placeholder="Utilisateur" aria-label="Utilisateur" />
        <input v-model="filters.from" type="date" class="input" aria-label="Du" />
        <input v-model="filters.to" type="date" class="input" aria-label="Au" />
        <button type="submit" class="btn-primary">Filtrer</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="table-head"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Utilisateur</th><th class="px-4 py-3">Action</th><th class="px-4 py-3">Objet</th><th class="px-4 py-3" /></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <template v-for="log in logs.data" :key="log.id">
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3">{{ formatDateTime(log.created_at) }}</td>
                        <td class="px-4 py-3">{{ log.user_name ?? 'Système' }}</td>
                        <td class="px-4 py-3"><code class="text-xs">{{ log.action }}</code></td>
                        <td class="px-4 py-3">{{ log.subject_label }} <span v-if="log.subject_type" class="text-xs text-slate-400">({{ log.subject_type }})</span></td>
                        <td class="px-4 py-3 text-right">
                            <button v-if="log.old_values || log.new_values || log.meta" type="button" class="text-brand-600 hover:underline" @click="opened = opened === log.id ? null : log.id">
                                {{ opened === log.id ? 'Masquer' : 'Détails' }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="opened === log.id" class="bg-slate-50">
                        <td colspan="5" class="px-4 py-3">
                            <div class="grid gap-3 md:grid-cols-3">
                                <div><div class="mb-1 text-xs font-semibold uppercase text-slate-500">Avant</div><pre class="overflow-x-auto rounded bg-white p-2 text-xs">{{ log.old_values ?? '—' }}</pre></div>
                                <div><div class="mb-1 text-xs font-semibold uppercase text-slate-500">Après</div><pre class="overflow-x-auto rounded bg-white p-2 text-xs">{{ log.new_values ?? '—' }}</pre></div>
                                <div><div class="mb-1 text-xs font-semibold uppercase text-slate-500">Contexte</div><pre class="overflow-x-auto rounded bg-white p-2 text-xs">{{ log.meta ?? '—' }}</pre></div>
                            </div>
                        </td>
                    </tr>
                </template>
                <tr v-if="!logs.data.length"><td colspan="5" class="px-4 py-8 text-center text-slate-500">Aucune entrée.</td></tr>
            </tbody>
        </table>
    </div>
    <Pagination :links="logs.links" />
</template>
