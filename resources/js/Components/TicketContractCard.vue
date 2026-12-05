<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { FileSignature } from '@lucide/vue';
import { hours } from '../Composables/contracts';

/** Rattachement d'un ticket à un contrat actif du client (le temps passé est décompté à la clôture). */
const props = defineProps({ contracts: Object, ticketId: Number, canUpdate: Boolean });
const selected = ref(props.contracts.current?.id ?? '');
const save = () => router.put(route('tickets.contract', props.ticketId), { contract_id: selected.value || null }, { preserveScroll: true });
</script>

<template>
    <section v-if="contracts.current || contracts.options.length" class="card p-5 text-sm">
        <div class="mb-2 flex items-center gap-2 text-xs font-semibold tracking-wide text-slate-500 uppercase"><FileSignature class="h-4 w-4" /> Contrat</div>
        <div v-if="contracts.current" class="mb-3 rounded-lg bg-emerald-50 p-3 text-emerald-900">
            <Link :href="route('contracts.show', contracts.current.id)" class="font-semibold hover:underline">{{ contracts.current.number }} — {{ contracts.current.title }}</Link>
            <div v-if="contracts.current.included_minutes !== null" class="text-xs">Reste {{ hours(contracts.current.remaining_minutes) }} sur {{ hours(contracts.current.included_minutes) }}</div>
        </div>
        <div v-if="canUpdate" class="flex gap-2">
            <select v-model="selected" class="input" aria-label="Contrat"><option value="">Hors contrat</option><option v-for="o in contracts.options" :key="o.id" :value="o.id">{{ o.label }}</option></select>
            <button type="button" class="btn-secondary" :disabled="selected === (contracts.current?.id ?? '')" @click="save">OK</button>
        </div>
    </section>
</template>
