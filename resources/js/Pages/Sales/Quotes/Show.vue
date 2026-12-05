<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Check, Copy, Download, ExternalLink, FileText, Mail, Pencil, Receipt, Trash2, X } from '@lucide/vue';
import Badge from '../../../Components/Badge.vue';
import Modal from '../../../Components/Modal.vue';
import DocumentPreview from '../../../Components/DocumentPreview.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date, money, relative } from '../../../Composables/format';
import { invoiceBadge, quoteStatuses } from '../../../Composables/sales';

const props = defineProps({ quote: Object, document: Object, invoices: Array, statuses: Object });
const { can } = useAuth();
const q = props.quote;
const st = quoteStatuses[q.status];
const answerable = ['draft', 'sent'].includes(q.status);

const acceptForm = useForm({ name: q.customer.display_name, signature: null });
const refuseForm = useForm({ reason: '' });
const depositForm = useForm({ percent: 30 });
const modal = ref(null);
const copied = ref(false);

const send = () => router.post(route('quotes.send', q.id), {}, { preserveScroll: true });
const accept = () => acceptForm.post(route('quotes.accept', q.id), { onSuccess: () => (modal.value = null) });
const refuse = () => refuseForm.post(route('quotes.refuse', q.id), { onSuccess: () => (modal.value = null) });
const invoice = () => router.post(route('quotes.invoice', q.id));
const deposit = () => depositForm.post(route('quotes.invoice', q.id));
const duplicate = () => router.post(route('quotes.duplicate', q.id));
function destroy() {
    if (window.confirm(`Supprimer le devis ${q.number} ?`)) router.delete(route('quotes.destroy', q.id));
}
async function copyLink() {
    await navigator.clipboard.writeText(q.portal_url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}
</script>

<template>
    <Head :title="`Devis ${q.number}`" />
    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="font-mono text-2xl font-bold text-slate-900">{{ q.number }}</h1>
                <Badge :color="st.color">{{ st.label }}</Badge>
            </div>
            <p class="mt-1 text-sm text-slate-500">
                <Link :href="route('customers.show', q.customer.id)" class="link">{{ q.customer.display_name }}</Link>
                <template v-if="q.ticket"> · ticket <Link :href="route('tickets.show', q.ticket.id)" class="link font-mono">{{ q.ticket.number }}</Link></template>
                · créé {{ relative(q.created_at) }} par {{ q.creator }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button v-if="can('quotes.delete') && ['draft', 'refused', 'expired'].includes(q.status)" type="button" class="btn-icon ring-1 ring-slate-300" aria-label="Supprimer" @click="destroy"><Trash2 class="h-4 w-4" /></button>
            <a :href="route('quotes.pdf', q.id)" target="_blank" class="btn-secondary"><Download class="h-4 w-4" /> PDF</a>
            <button v-if="can('quotes.create')" type="button" class="btn-secondary" @click="duplicate"><Copy class="h-4 w-4" /> Dupliquer</button>
            <Link v-if="q.editable && can('quotes.update')" :href="route('quotes.edit', q.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Modifier</Link>
            <button v-if="answerable && can('quotes.update')" type="button" class="btn-primary" @click="send"><Mail class="h-4 w-4" /> {{ q.status === 'sent' ? 'Renvoyer' : 'Envoyer au client' }}</button>
            <template v-if="q.status === 'accepted' && can('invoices.create')">
                <button type="button" class="btn-secondary" @click="modal = 'deposit'">Facturer un acompte</button>
                <button type="button" class="btn-primary" @click="invoice"><Receipt class="h-4 w-4" /> Facturer</button>
            </template>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-[1fr_320px]">
        <DocumentPreview :doc="document" />

        <aside class="space-y-6">
            <section v-if="answerable && can('quotes.update')" class="card p-5">
                <h2 class="card-title">Réponse du client</h2>
                <p class="mt-1 text-sm text-slate-500">Le client peut répondre en ligne. S'il répond au comptoir ou par téléphone, notez-le ici.</p>
                <div class="mt-4 grid grid-cols-2 gap-2">
                    <button type="button" class="btn bg-emerald-600 text-white hover:bg-emerald-700" @click="modal = 'accept'"><Check class="h-4 w-4" /> Accepté</button>
                    <button type="button" class="btn-secondary" @click="modal = 'refuse'"><X class="h-4 w-4" /> Refusé</button>
                </div>
            </section>

            <section v-if="q.status === 'accepted'" class="card p-5">
                <h2 class="card-title">Accord du client</h2>
                <p class="mt-2 text-sm text-slate-600">Accepté le {{ date(document.accepted_at) }} par <strong>{{ document.accepted_by_name }}</strong>.</p>
                <img v-if="q.has_signature" :src="route('quotes.signature', q.id)" alt="Signature du client" class="mt-3 h-24 w-full rounded-lg bg-slate-50 object-contain ring-1 ring-slate-200" />
            </section>
            <section v-if="q.status === 'refused'" class="card p-5">
                <h2 class="card-title">Refusé</h2>
                <p class="mt-2 text-sm text-slate-600">{{ q.refusal_reason || 'Aucun motif indiqué.' }}</p>
            </section>

            <section class="card p-5">
                <h2 class="card-title">Lien client</h2>
                <p class="mt-1 text-sm text-slate-500">Page où le client consulte, signe ou refuse le devis.</p>
                <div class="mt-3 flex gap-2">
                    <button type="button" class="btn-secondary flex-1" :disabled="q.status === 'draft'" @click="copyLink"><Copy class="h-4 w-4" /> {{ copied ? 'Copié !' : 'Copier le lien' }}</button>
                    <a v-if="q.status !== 'draft'" :href="q.portal_url" target="_blank" class="btn-icon ring-1 ring-slate-300" aria-label="Ouvrir"><ExternalLink class="h-4 w-4" /></a>
                </div>
                <p v-if="q.status === 'draft'" class="mt-2 text-xs text-slate-400">Disponible une fois le devis envoyé.</p>
                <dl class="mt-4 space-y-1 text-sm text-slate-600">
                    <div v-if="q.sent_at" class="flex justify-between"><dt>Envoyé</dt><dd>{{ date(q.sent_at) }}</dd></div>
                    <div v-if="q.reminded_at" class="flex justify-between"><dt>Relancé</dt><dd>{{ date(q.reminded_at) }}</dd></div>
                </dl>
            </section>

            <section v-if="q.margin" class="card p-5">
                <h2 class="card-title">Marge estimée</h2>
                <dl class="mt-3 space-y-1 text-sm">
                    <div class="flex justify-between text-slate-600"><dt>Coût des pièces</dt><dd>{{ money(q.margin.cost) }}</dd></div>
                    <div class="flex justify-between font-semibold" :class="q.margin.margin >= 0 ? 'text-emerald-700' : 'text-red-600'"><dt>Marge HTVA</dt><dd>{{ money(q.margin.margin) }}</dd></div>
                </dl>
                <p v-if="!q.margin.complete" class="mt-2 text-xs text-slate-400">Certaines lignes n'ont pas de coût connu.</p>
            </section>

            <section v-if="invoices.length" class="card p-5">
                <h2 class="card-title">Factures liées</h2>
                <ul class="mt-3 space-y-2">
                    <li v-for="i in invoices" :key="i.id">
                        <Link :href="route('invoices.show', i.id)" class="flex items-center justify-between rounded-lg px-3 py-2 ring-1 ring-slate-200 hover:bg-slate-50">
                            <span class="text-sm font-medium">{{ i.label }}<span v-if="i.is_deposit" class="text-slate-400"> (acompte)</span></span>
                            <Badge :color="invoiceBadge(i).color">{{ invoiceBadge(i).label }}</Badge>
                        </Link>
                    </li>
                </ul>
            </section>

            <section v-if="q.internal_notes" class="card p-5">
                <h2 class="card-title">Note interne</h2>
                <p class="mt-2 text-sm whitespace-pre-line text-slate-600">{{ q.internal_notes }}</p>
            </section>
        </aside>
    </div>

    <Modal :show="modal === 'accept'" title="Noter l'accord du client" @close="modal = null">
        <label class="label" for="accept-name">Nom de la personne qui accepte</label>
        <input id="accept-name" v-model="acceptForm.name" class="input" />
        <p v-if="acceptForm.errors.name" class="mt-1 text-sm text-red-600">{{ acceptForm.errors.name }}</p>
        <p v-if="acceptForm.errors.quote" class="mt-2 text-sm text-red-600">{{ acceptForm.errors.quote }}</p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="modal = null">Annuler</button>
            <button type="button" class="btn-primary" :disabled="acceptForm.processing" @click="accept">Confirmer l'accord</button>
        </div>
    </Modal>
    <Modal :show="modal === 'refuse'" title="Noter le refus" @close="modal = null">
        <label class="label" for="refuse-reason">Motif (facultatif)</label>
        <textarea id="refuse-reason" v-model="refuseForm.reason" rows="3" class="input" placeholder="Trop cher, appareil remplacé…" />
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="modal = null">Annuler</button>
            <button type="button" class="btn-danger" :disabled="refuseForm.processing" @click="refuse">Marquer refusé</button>
        </div>
    </Modal>
    <Modal :show="modal === 'deposit'" title="Facture d'acompte" @close="modal = null">
        <p class="text-sm text-slate-600">Une facture d'acompte est préparée (brouillon). Elle sera déduite automatiquement de la facture finale.</p>
        <label class="label mt-4" for="deposit-percent">Pourcentage du devis</label>
        <div class="flex items-center gap-2">
            <input id="deposit-percent" v-model="depositForm.percent" type="number" min="1" max="99" class="input w-28" /> %
            <span class="ml-auto font-semibold">{{ money((Number(document.total_gross) * Number(depositForm.percent)) / 100) }}</span>
        </div>
        <p v-if="depositForm.errors.percent" class="mt-1 text-sm text-red-600">{{ depositForm.errors.percent }}</p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="modal = null">Annuler</button>
            <button type="button" class="btn-primary" :disabled="depositForm.processing" @click="deposit">Préparer l'acompte</button>
        </div>
    </Modal>
</template>
