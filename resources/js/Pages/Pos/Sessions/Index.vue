<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Lock, Plus } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Pagination from '../../../Components/Pagination.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import Badge from '../../../Components/Badge.vue';
import { money } from '../../../Composables/format';
import { formatDateTime } from '../../../Composables/useAuth';

defineProps({ sessions: Object, registers: Array, canManage: Boolean });
const form = useForm({ name: '' });
const add = () => form.post(route('pos.registers.store'), { preserveScroll: true, onSuccess: () => form.reset() });
const rename = (r) => { const name = prompt('Nom de la caisse', r.name); if (name) router.put(route('pos.registers.update', r.id), { name, is_active: r.is_active }, { preserveScroll: true }); };
const toggle = (r) => router.put(route('pos.registers.update', r.id), { name: r.name, is_active: !r.is_active }, { preserveScroll: true });
</script>

<template>
    <Head title="Clôtures de caisse" />
    <Link :href="route('pos.terminal')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Caisse</Link>
    <PageHeader title="Clôtures de caisse" subtitle="Rapports Z numérotés, figés et chaînés, avec le grand total perpétuel du magasin." :icon="Lock" />
    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead class="table-head"><tr><th class="px-6 py-3">Rapport</th><th class="px-6 py-3">Caisse</th><th class="px-6 py-3">Ouverture</th><th class="px-6 py-3">Clôture</th><th class="px-6 py-3 text-right">Chiffre</th><th class="px-6 py-3 text-right">Écart espèces</th><th class="px-6 py-3 text-right">Grand total</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="s in sessions.data" :key="s.id" class="cursor-pointer hover:bg-slate-50/70" @click="router.visit(route('pos.sessions.show', s.id))">
                        <td class="px-6 py-3 font-mono font-medium"><Badge v-if="s.status === 'open'" color="emerald">En cours</Badge><span v-else>{{ s.number }}</span></td>
                        <td class="px-6 py-3">{{ s.register }}</td>
                        <td class="px-6 py-3 whitespace-nowrap">{{ formatDateTime(s.opened_at) }}<div class="text-xs text-slate-500">{{ s.opened_by }}</div></td>
                        <td class="px-6 py-3 whitespace-nowrap">{{ s.closed_at ? formatDateTime(s.closed_at) : '—' }}<div class="text-xs text-slate-500">{{ s.closed_by }}</div></td>
                        <td class="px-6 py-3 text-right tabular-nums">{{ s.total_gross !== null ? money(s.total_gross) : '—' }}</td>
                        <td class="px-6 py-3 text-right tabular-nums" :class="Number(s.cash_difference) < 0 ? 'text-red-600' : Number(s.cash_difference) > 0 ? 'text-amber-700' : ''">{{ s.cash_difference !== null ? money(s.cash_difference) : '—' }}</td>
                        <td class="px-6 py-3 text-right font-medium tabular-nums">{{ s.grand_total !== null ? money(s.grand_total) : '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-if="!sessions.data.length" :icon="Lock" title="Aucune session" text="Ouvrez la caisse pour commencer à vendre." />
    </div>
    <Pagination :links="sessions.links" />

    <section v-if="canManage" class="card mt-6 p-5">
        <h2 class="card-title mb-3">Caisses du magasin</h2>
        <ul class="divide-y divide-slate-100 text-sm">
            <li v-for="r in registers" :key="r.id" class="flex items-center justify-between gap-3 py-2">
                <span class="font-medium" :class="r.is_active ? '' : 'text-slate-400 line-through'">{{ r.name }}</span>
                <span class="flex items-center gap-2"><Badge v-if="r.open_count" color="emerald">Ouverte</Badge><button type="button" class="link" @click="rename(r)">Renommer</button><button type="button" class="link" @click="toggle(r)">{{ r.is_active ? 'Désactiver' : 'Réactiver' }}</button></span>
            </li>
        </ul>
        <form class="mt-3 flex gap-2" @submit.prevent="add"><input v-model="form.name" class="input" placeholder="Nouvelle caisse (ex. Comptoir 2)" aria-label="Nom de la caisse" /><button type="submit" class="btn-secondary" :disabled="!form.name"><Plus class="h-4 w-4" /> Ajouter</button></form>
    </section>
</template>
