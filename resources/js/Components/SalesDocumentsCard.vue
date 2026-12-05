<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { FilePlus2, FileText, ReceiptText, Tags } from '@lucide/vue';
import Badge from './Badge.vue';
import Modal from './Modal.vue';
import { useAuth } from '../Composables/useAuth';
import { api } from '../Composables/api';
import { date, money } from '../Composables/format';
import { invoiceBadge, quoteStatuses } from '../Composables/sales';

/** Devis et factures liés à un ticket (ticketId) ou à un client (customerId). */
const props = defineProps({
    documents: Object,
    ticketId: { type: Number, default: null },
    customerId: { type: Number, default: null },
});
const { can, feature } = useAuth();
const quotesOn = () => feature('quotes');

const grid = ref({ open: false, loading: false, items: [], selected: [], error: null });
async function openGrid() {
    grid.value = { open: true, loading: true, items: [], selected: [], error: null };
    try {
        grid.value.items = await api(route('tickets.repair-prices', props.ticketId));
    } catch (e) {
        grid.value.error = e.message;
    }
    grid.value.loading = false;
}
function quoteFromGrid() {
    router.post(route('tickets.quote', props.ticketId), { repair_price_ids: grid.value.selected }, { onSuccess: () => (grid.value.open = false) });
}
function invoiceTicket() {
    router.post(route('tickets.invoice', props.ticketId));
}
const createParams = () => (props.ticketId ? { ticket: props.ticketId } : { customer: props.customerId });
</script>

<template>
    <section class="card p-5">
        <div class="mb-3 text-xs font-semibold tracking-wide text-slate-500 uppercase">Devis et factures</div>
        <div class="mb-4 flex flex-wrap gap-2">
            <button v-if="ticketId && can('quotes.create') && quotesOn()" type="button" class="btn-secondary" @click="openGrid"><Tags class="h-4 w-4" /> Devis depuis la grille</button>
            <Link v-if="can('quotes.create') && quotesOn()" :href="route('quotes.create', createParams())" class="btn-secondary"><FilePlus2 class="h-4 w-4" /> Nouveau devis</Link>
            <button v-if="ticketId && can('invoices.create')" type="button" class="btn-primary" @click="invoiceTicket"><ReceiptText class="h-4 w-4" /> Facturer</button>
            <Link v-else-if="can('invoices.create')" :href="route('invoices.create', createParams())" class="btn-secondary"><ReceiptText class="h-4 w-4" /> Nouvelle facture</Link>
        </div>
        <ul v-if="documents.quotes.length || documents.invoices.length" class="divide-y divide-slate-100 text-sm">
            <li v-for="q in documents.quotes" :key="'q' + q.id">
                <Link :href="route('quotes.show', q.id)" class="flex items-center justify-between gap-3 py-2 hover:text-brand-700">
                    <span class="flex min-w-0 items-center gap-2"><FileText class="h-4 w-4 shrink-0 text-slate-400" /><span class="truncate font-medium">Devis {{ q.number ?? 'brouillon' }}</span></span>
                    <span class="flex shrink-0 items-center gap-2"><span class="font-mono">{{ money(q.total_gross) }}</span><Badge :color="quoteStatuses[q.status]?.color">{{ quoteStatuses[q.status]?.label }}</Badge></span>
                </Link>
            </li>
            <li v-for="i in documents.invoices" :key="'i' + i.id">
                <Link :href="route('invoices.show', i.id)" class="flex items-center justify-between gap-3 py-2 hover:text-brand-700">
                    <span class="flex min-w-0 items-center gap-2"><ReceiptText class="h-4 w-4 shrink-0 text-slate-400" /><span class="truncate font-medium">{{ i.label }}</span><span v-if="i.issue_date" class="hidden text-xs text-slate-400 sm:inline">{{ date(i.issue_date) }}</span></span>
                    <span class="flex shrink-0 items-center gap-2"><span class="font-mono">{{ money(i.total_gross) }}</span><Badge :color="invoiceBadge(i).color">{{ invoiceBadge(i).label }}</Badge></span>
                </Link>
            </li>
        </ul>
        <p v-else class="text-sm text-slate-500">Aucun devis ni facture pour l'instant.</p>

        <Modal :show="grid.open" title="Devis depuis la grille de tarifs" @close="grid.open = false">
            <p v-if="grid.loading" class="text-sm text-slate-500">Chargement…</p>
            <p v-else-if="grid.error" class="text-sm text-red-600">{{ grid.error }}</p>
            <div v-else-if="!grid.items.length" class="text-sm text-slate-600">
                Aucun tarif pour cet appareil. Ajoutez-en dans <Link :href="route('repair-prices.index')" class="link">Catalogue › Grille de tarifs</Link>.
            </div>
            <div v-else class="space-y-2">
                <label v-for="p in grid.items" :key="p.id" class="flex cursor-pointer items-center gap-3 rounded-lg p-3 ring-1 ring-slate-200 has-[:checked]:bg-brand-50/60 has-[:checked]:ring-brand-500">
                    <input v-model="grid.selected" type="checkbox" :value="p.id" class="rounded border-slate-300 text-brand-600" />
                    <span class="flex-1"><span class="font-medium text-slate-900">{{ p.label }}</span><span class="block text-xs text-slate-500">{{ p.model ?? 'Tous modèles' }}<template v-if="p.duration_minutes"> · {{ p.duration_minutes }} min</template></span></span>
                    <span class="font-mono text-sm font-semibold">{{ money(p.price) }}</span>
                </label>
            </div>
            <template #footer>
                <button type="button" class="btn-secondary" @click="grid.open = false">Annuler</button>
                <button type="button" class="btn-primary" :disabled="!grid.selected.length" @click="quoteFromGrid">Créer le devis</button>
            </template>
        </Modal>
    </section>
</template>
