<script setup>
import { reactive, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { FileText, Plus, Search } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import Badge from '../../../Components/Badge.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date, money } from '../../../Composables/format';
import { quoteStatuses } from '../../../Composables/sales';

const props = defineProps({ quotes: Object, filters: Object, statuses: Object });
const { auth, can } = useAuth();
const f = reactive({ search: props.filters.search ?? '', status: props.filters.status ?? '', store: props.filters.store ?? '' });
const tabs = [['', 'Tous'], ['draft', 'Brouillons'], ['sent', 'En attente de réponse'], ['accepted', 'Acceptés'], ['refused', 'Refusés'], ['expired', 'Expirés'], ['invoiced', 'Facturés']];
let t;
const apply = () => router.get(route('quotes.index'), Object.fromEntries(Object.entries(f).filter(([, v]) => v)), { preserveState: true, replace: true });
watch(() => f.search, () => { clearTimeout(t); t = setTimeout(apply, 300); });
watch(() => [f.status, f.store], apply);
</script>

<template>
    <Head title="Devis" />
    <PageHeader title="Devis" subtitle="Envoyés par e-mail, acceptés en ligne avec signature, convertis en facture en un clic." :icon="FileText">
        <Link v-if="can('quotes.create')" :href="route('quotes.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau devis</Link>
    </PageHeader>

    <div class="mb-4 flex gap-1 overflow-x-auto border-b border-slate-200">
        <button v-for="[key, label] in tabs" :key="key" type="button" class="-mb-px border-b-2 px-4 py-2.5 text-sm font-medium whitespace-nowrap transition"
            :class="f.status === key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-800'" @click="f.status = key">{{ label }}</button>
    </div>

    <div class="card overflow-hidden">
        <div class="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-[1fr_auto]">
            <div class="relative">
                <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" type="search" class="input pl-9" placeholder="N° de devis, objet, client…" aria-label="Rechercher" />
            </div>
            <select v-if="auth.stores?.length > 1" v-model="f.store" class="input md:w-44" aria-label="Magasin"><option value="">Magasin actif</option><option value="all">Tous mes magasins</option></select>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Devis</th><th class="px-6 py-3">Client</th><th class="px-6 py-3">Objet</th><th class="px-6 py-3">Statut</th><th class="px-6 py-3">Validité</th><th class="px-6 py-3 text-right">Total TVAC</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="q in quotes.data" :key="q.id" class="cursor-pointer transition hover:bg-slate-50/70" @click="router.visit(route('quotes.show', q.id))">
                        <td class="px-6 py-3.5 whitespace-nowrap">
                            <Link :href="route('quotes.show', q.id)" class="font-mono font-semibold text-brand-700" @click.stop>{{ q.number }}</Link>
                            <div class="text-xs text-slate-500">{{ date(q.issue_date) }}</div>
                        </td>
                        <td class="px-6 py-3.5 font-medium text-slate-900">{{ q.customer }}</td>
                        <td class="px-6 py-3.5 text-slate-600">
                            <div class="max-w-xs truncate">{{ q.title || '—' }}</div>
                            <div v-if="q.ticket" class="font-mono text-xs text-slate-400">{{ q.ticket }}</div>
                        </td>
                        <td class="px-6 py-3.5"><Badge :color="quoteStatuses[q.status].color">{{ quoteStatuses[q.status].label }}</Badge></td>
                        <td class="px-6 py-3.5 whitespace-nowrap text-slate-600">{{ date(q.valid_until) }}</td>
                        <td class="px-6 py-3.5 text-right font-semibold whitespace-nowrap tabular-nums">{{ money(q.total_gross) }}</td>
                    </tr>
                </tbody>
            </table>
            <EmptyState v-if="!quotes.data.length" :icon="FileText" title="Aucun devis" text="Créez un devis depuis un ticket (grille de tarifs) ou depuis zéro.">
                <Link v-if="can('quotes.create')" :href="route('quotes.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau devis</Link>
            </EmptyState>
        </div>
    </div>
    <Pagination :links="quotes.links" />
</template>
