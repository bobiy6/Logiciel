<script setup>
import { Link } from '@inertiajs/vue3';
import { FileSignature, Plus } from '@lucide/vue';
import Badge from './Badge.vue';
import { date } from '../Composables/format';
import { contractStatusColors, hours } from '../Composables/contracts';

/** Contrats d'un client (fiche client). */
defineProps({ contracts: Object, customerId: Number });
</script>

<template>
    <section class="card p-5">
        <div class="mb-3 flex items-center justify-between">
            <div class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Contrats</div>
            <Link v-if="contracts.canCreate" :href="route('contracts.create', { customer_id: customerId })" class="btn-icon" title="Nouveau contrat" aria-label="Nouveau contrat"><Plus class="h-4 w-4" /></Link>
        </div>
        <ul v-if="contracts.items.length" class="divide-y divide-slate-100 text-sm">
            <li v-for="c in contracts.items" :key="c.id" class="py-2">
                <div class="flex items-start justify-between gap-2">
                    <Link :href="route('contracts.show', c.id)" class="font-medium text-slate-900 hover:text-brand-700">{{ c.title }}</Link>
                    <Badge :color="c.expiring ? 'amber' : contractStatusColors[c.status]">{{ c.expiring ? 'Expire bientôt' : c.status_label }}</Badge>
                </div>
                <div class="text-xs text-slate-500">{{ c.number }} · jusqu'au {{ date(c.ends_on) }}<span v-if="c.included_minutes !== null"> · reste {{ hours(c.remaining_minutes) }}</span></div>
            </li>
        </ul>
        <p v-else class="flex items-center gap-2 text-sm text-slate-500"><FileSignature class="h-4 w-4" /> Aucun contrat.</p>
    </section>
</template>
