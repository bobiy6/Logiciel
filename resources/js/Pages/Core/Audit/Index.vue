<script setup>
import { reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown, Download, Filter, Link2, ScrollText } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Avatar from '../../../Components/Avatar.vue';
import Badge from '../../../Components/Badge.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { formatDateTime, useAuth } from '../../../Composables/useAuth';
import { actorName, auditLabel } from '../../../Composables/auditLabels';

const props = defineProps({ logs: { type: Object, required: true }, filters: { type: Object, required: true }, actions: { type: Array, required: true } });
const { can } = useAuth();
const filters = reactive({ action: props.filters.action ?? '', user: props.filters.user ?? '', from: props.filters.from ?? '', to: props.filters.to ?? '' });
const opened = ref(null);

const clean = () => Object.fromEntries(Object.entries(filters).filter(([, v]) => v));
const apply = () => router.get(route('audit.index'), clean(), { preserveState: true });
const exportUrl = () => route('audit.export', clean());
const pretty = (v) => (v ? JSON.stringify(v, null, 2) : '—');
</script>

<template>
    <Head title="Journal d'audit" />
    <PageHeader title="Journal d'audit" subtitle="Historique non modifiable des actions sensibles." :icon="ScrollText">
        <a v-if="can('audit.export')" :href="exportUrl()" class="btn-secondary"><Download class="h-4 w-4" /> Exporter</a>
    </PageHeader>

    <div class="mb-6 flex items-start gap-3 rounded-xl bg-white p-4 text-sm text-slate-600 shadow-sm ring-1 ring-slate-200">
        <Link2 class="mt-0.5 h-5 w-5 shrink-0 text-brand-500" />
        Chaque entrée est chaînée à la précédente par une empreinte : toute modification ou suppression serait détectée.
    </div>

    <div class="card overflow-hidden">
        <form class="grid gap-3 border-b border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-5" @submit.prevent="apply">
            <select v-model="filters.action" class="input" aria-label="Action">
                <option value="">Toutes les actions</option>
                <option v-for="a in actions" :key="a" :value="a">{{ auditLabel(a).label }}</option>
            </select>
            <input v-model="filters.user" class="input" placeholder="Utilisateur" aria-label="Utilisateur" />
            <input v-model="filters.from" type="date" class="input" aria-label="Du" />
            <input v-model="filters.to" type="date" class="input" aria-label="Au" />
            <button type="submit" class="btn-primary"><Filter class="h-4 w-4" /> Filtrer</button>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Date</th><th class="px-6 py-3">Utilisateur</th><th class="px-6 py-3">Action</th><th class="px-6 py-3">Objet</th><th class="px-6 py-3"><span class="sr-only">Détails</span></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <template v-for="log in logs.data" :key="log.id">
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="px-6 py-3.5 whitespace-nowrap text-slate-600">{{ formatDateTime(log.created_at) }}</td>
                            <td class="px-6 py-3.5"><div class="flex items-center gap-2.5"><Avatar :name="actorName(log.user_name)" size="sm" /><span class="font-medium text-slate-900">{{ actorName(log.user_name) }}</span></div></td>
                            <td class="px-6 py-3.5"><Badge :color="auditLabel(log.action).color">{{ auditLabel(log.action).label }}</Badge></td>
                            <td class="px-6 py-3.5 text-slate-700">{{ log.subject_label || '—' }}</td>
                            <td class="px-6 py-3.5 text-right">
                                <button v-if="log.old_values || log.new_values || log.meta" type="button" class="btn-icon" :aria-label="opened === log.id ? 'Masquer' : 'Détails'" @click="opened = opened === log.id ? null : log.id">
                                    <ChevronDown class="h-4 w-4 transition" :class="{ 'rotate-180': opened === log.id }" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="opened === log.id" class="bg-slate-50">
                            <td colspan="5" class="px-6 py-4">
                                <div class="grid gap-3 md:grid-cols-3">
                                    <div v-for="[title, val] in [['Avant', log.old_values], ['Après', log.new_values], ['Contexte', log.meta]]" :key="title">
                                        <div class="mb-1.5 text-xs font-semibold tracking-wide text-slate-500 uppercase">{{ title }}</div>
                                        <pre class="max-h-64 overflow-auto rounded-lg bg-slate-900 p-3 text-xs leading-5 text-slate-100">{{ pretty(val) }}</pre>
                                    </div>
                                </div>
                                <div class="mt-2 font-mono text-[11px] text-slate-400">{{ log.action }}</div>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
            <EmptyState v-if="!logs.data.length" :icon="ScrollText" title="Aucune entrée" text="Aucune action ne correspond à ces filtres." />
        </div>
    </div>
    <Pagination :links="logs.links" />
</template>
