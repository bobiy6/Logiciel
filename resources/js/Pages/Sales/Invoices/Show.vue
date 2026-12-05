<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Ban, Banknote, Copy, Download, FileMinus, Lock, Mail, Pencil, Stamp, Trash2 } from '@lucide/vue';
import Badge from '../../../Components/Badge.vue';
import Modal from '../../../Components/Modal.vue';
import DocumentPreview from '../../../Components/DocumentPreview.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date, money, relative } from '../../../Composables/format';
import { invoiceBadge } from '../../../Composables/sales';

const props = defineProps({ invoice: Object, document: Object, paymentMethods: Object, cashLimit: String, points: { type: Object, default: null } });
const { can } = useAuth();
const inv = computed(() => props.invoice);
const isCredit = computed(() => inv.value.type === 'credit_note');
const isDraft = computed(() => inv.value.status === 'draft');
const badge = computed(() => invoiceBadge(inv.value));
const today = new Date().toISOString().slice(0, 10);

const modal = ref(null);
const payForm = useForm({ amount: inv.value.balance, method: Object.keys(props.paymentMethods)[0] ?? 'card', paid_on: today, reference: '', notes: '' });
const cancelForm = useForm({ reason: '' });
const issueForm = useForm({ send: false });
const copied = ref(false);

function openPayment() {
    payForm.reset();
    payForm.amount = inv.value.balance;
    payForm.paid_on = today;
    modal.value = 'payment';
}
const pay = () => payForm.post(route('invoices.payments.store', inv.value.id), { preserveScroll: true, onSuccess: () => (modal.value = null) });
const issue = () => issueForm.post(route('invoices.issue', inv.value.id), { onSuccess: () => (modal.value = null) });
const cancel = () => cancelForm.post(route('invoices.cancel', inv.value.id), { onSuccess: () => (modal.value = null) });
const send = () => router.post(route('invoices.send', inv.value.id), {}, { preserveScroll: true });
const creditNote = () => router.post(route('invoices.credit-note', inv.value.id));
function destroyDraft() {
    if (window.confirm('Supprimer ce brouillon ?')) router.delete(route('invoices.destroy', inv.value.id));
}
function deletePayment(p) {
    if (window.confirm(`Supprimer le paiement de ${money(p.amount)} ?`)) router.delete(route('payments.destroy', p.id), { preserveScroll: true });
}
async function copyLink() {
    await navigator.clipboard.writeText(inv.value.portal_url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}
const cashWarning = computed(() => payForm.method === 'cash' && props.cashLimit && Number(payForm.amount) > Number(props.cashLimit) && !isCredit.value);
</script>

<template>
    <Head :title="inv.label" />
    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold text-slate-900" :class="{ 'font-mono': inv.number }">{{ inv.number || (isCredit ? 'Note de crédit — brouillon' : 'Facture — brouillon') }}</h1>
                <Badge :color="badge.color">{{ badge.label }}</Badge>
                <Badge v-if="inv.is_deposit" color="sky">Acompte</Badge>
                <span v-if="!isDraft" class="inline-flex items-center gap-1 text-xs text-slate-400" title="Document figé"><Lock class="h-3.5 w-3.5" /> Figé</span>
            </div>
            <p class="mt-1 text-sm text-slate-500">
                <Link :href="route('customers.show', inv.customer.id)" class="link">{{ inv.customer.display_name }}</Link>
                <template v-if="inv.ticket"> · ticket <Link :href="route('tickets.show', inv.ticket.id)" class="link font-mono">{{ inv.ticket.number }}</Link></template>
                <template v-if="inv.quote"> · devis <Link :href="route('quotes.show', inv.quote.id)" class="link font-mono">{{ inv.quote.number }}</Link></template>
                <template v-if="inv.credited"> · crédite <Link :href="route('invoices.show', inv.credited.id)" class="link font-mono">{{ inv.credited.number }}</Link></template>
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <template v-if="isDraft">
                <button type="button" class="btn-icon ring-1 ring-slate-300" aria-label="Supprimer le brouillon" @click="destroyDraft"><Trash2 class="h-4 w-4" /></button>
                <a :href="route('invoices.pdf', inv.id)" target="_blank" class="btn-secondary"><Download class="h-4 w-4" /> Aperçu PDF</a>
                <Link :href="route('invoices.edit', inv.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Modifier</Link>
                <button v-if="can(isCredit ? 'credit_notes.create' : 'invoices.issue')" type="button" class="btn-primary" @click="modal = 'issue'"><Stamp class="h-4 w-4" /> Émettre</button>
            </template>
            <template v-else>
                <a :href="route('invoices.pdf', inv.id)" target="_blank" class="btn-secondary"><Download class="h-4 w-4" /> PDF</a>
                <button type="button" class="btn-secondary" @click="send"><Mail class="h-4 w-4" /> Envoyer</button>
                <button v-if="!isCredit && can('credit_notes.create') && Number(inv.amount_credited) < Number(inv.total_gross)" type="button" class="btn-secondary" @click="creditNote"><FileMinus class="h-4 w-4" /> Note de crédit</button>
                <button v-if="!isCredit && can('invoices.cancel') && Number(inv.amount_credited) === 0" type="button" class="btn-secondary text-red-600" @click="modal = 'cancel'"><Ban class="h-4 w-4" /> Annuler</button>
                <button v-if="can('payments.create') && Number(inv.balance) > 0" type="button" class="btn-primary" @click="openPayment"><Banknote class="h-4 w-4" /> {{ isCredit ? 'Rembourser' : 'Encaisser' }}</button>
            </template>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-[1fr_340px]">
        <DocumentPreview :doc="document" />

        <aside class="space-y-6">
            <section v-if="!isDraft" class="card p-5">
                <h2 class="card-title">{{ isCredit ? 'Remboursement' : 'Paiement' }}</h2>
                <dl class="mt-3 space-y-1.5 text-sm">
                    <div class="flex justify-between text-slate-600"><dt>Total</dt><dd class="tabular-nums">{{ money(inv.total_gross) }}</dd></div>
                    <div v-if="Number(inv.amount_credited)" class="flex justify-between text-slate-600"><dt>Crédité</dt><dd class="tabular-nums">− {{ money(inv.amount_credited) }}</dd></div>
                    <div class="flex justify-between text-slate-600"><dt>{{ isCredit ? 'Imputé / remboursé' : 'Encaissé' }}</dt><dd class="tabular-nums">− {{ money(inv.amount_paid) }}</dd></div>
                    <div class="flex justify-between border-t border-slate-200 pt-2 text-base font-bold" :class="Number(inv.balance) > 0 ? (inv.is_overdue ? 'text-red-600' : 'text-slate-900') : 'text-emerald-700'">
                        <dt>{{ isCredit ? 'Reste à rembourser' : 'Reste à payer' }}</dt><dd class="tabular-nums">{{ money(inv.balance) }}</dd>
                    </div>
                </dl>
                <p v-if="inv.is_overdue" class="mt-2 text-xs text-red-600">Échue depuis le {{ date(document.due_date) }} · {{ inv.reminder_count }} rappel(s) envoyé(s)</p>
                <ul v-if="inv.payments?.length" class="mt-4 divide-y divide-slate-100 border-t border-slate-100">
                    <li v-for="p in inv.payments" :key="p.id" class="flex items-center justify-between gap-2 py-2.5 text-sm">
                        <div>
                            <div class="font-medium">{{ money(p.amount) }} · {{ paymentMethods[p.method] ?? p.method }}</div>
                            <div class="text-xs text-slate-500">{{ date(p.paid_on) }}{{ p.reference ? ` · ${p.reference}` : '' }} · {{ p.creator }}</div>
                        </div>
                        <button v-if="can('payments.delete')" type="button" class="btn-icon h-8 w-8 hover:text-red-600" aria-label="Supprimer le paiement" @click="deletePayment(p)"><Trash2 class="h-4 w-4" /></button>
                    </li>
                </ul>
            </section>

            <section v-if="inv.credit_notes?.length" class="card p-5">
                <h2 class="card-title">Notes de crédit</h2>
                <ul class="mt-3 space-y-2">
                    <li v-for="c in inv.credit_notes" :key="c.id">
                        <Link :href="route('invoices.show', c.id)" class="flex items-center justify-between rounded-lg px-3 py-2 text-sm ring-1 ring-slate-200 hover:bg-slate-50">
                            <span class="font-medium" :class="{ 'font-mono': c.number }">{{ c.number || 'Brouillon' }}</span><span class="tabular-nums">− {{ money(c.total_gross) }}</span>
                        </Link>
                    </li>
                </ul>
            </section>

            <section v-if="!isDraft && inv.portal_url" class="card p-5">
                <h2 class="card-title">Lien de téléchargement client</h2>
                <button type="button" class="btn-secondary mt-3 w-full" @click="copyLink"><Copy class="h-4 w-4" /> {{ copied ? 'Copié !' : 'Copier le lien du PDF' }}</button>
            </section>

            <section class="card p-5 text-sm text-slate-600">
                <h2 class="card-title mb-2">Historique</h2>
                <p>Créé {{ relative(inv.created_at) }} par {{ inv.creator }}.</p>
                <p v-if="inv.issued_at">Émis le {{ date(inv.issued_at) }} par {{ inv.issuer }}.</p>
                <p v-if="inv.sent_at">Envoyé par e-mail le {{ date(inv.sent_at) }}.</p>
                <p v-if="inv.hash" class="mt-2 font-mono text-xs text-slate-400" title="Empreinte d'intégrité (chaînée)">Empreinte {{ inv.hash }}…</p>
            </section>

            <section v-if="inv.internal_notes" class="card p-5">
                <h2 class="card-title">Note interne</h2>
                <p class="mt-2 text-sm whitespace-pre-line text-slate-600">{{ inv.internal_notes }}</p>
            </section>
        </aside>
    </div>

    <Modal :show="modal === 'payment'" :title="isCredit ? 'Enregistrer un remboursement' : 'Encaisser un paiement'" @close="modal = null">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="pay-amount">Montant</label>
                <input id="pay-amount" v-model="payForm.amount" inputmode="decimal" class="input text-right text-lg font-semibold" />
            </div>
            <div>
                <label class="label" for="pay-date">Date</label>
                <input id="pay-date" v-model="payForm.paid_on" type="date" :max="today" class="input" />
            </div>
        </div>
        <p v-if="payForm.errors.amount" class="mt-1 text-sm text-red-600">{{ payForm.errors.amount }}</p>
        <p v-else-if="cashWarning" class="mt-1 text-sm text-amber-700">La loi limite les paiements en espèces à {{ money(cashLimit) }}.</p>
        <div class="mt-4">
            <span class="label">Moyen de paiement</span>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                <label v-for="(label, key) in paymentMethods" :key="key"
                    class="flex cursor-pointer items-center justify-center rounded-lg px-3 py-2.5 text-center text-sm font-medium ring-1 ring-slate-300 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-700 has-[:checked]:ring-2 has-[:checked]:ring-brand-500">
                    <input v-model="payForm.method" type="radio" :value="key" class="sr-only" />{{ label }}
                </label>
            </div>
            <p v-if="payForm.errors.method" class="mt-1 text-sm text-red-600">{{ payForm.errors.method }}</p>
            <div v-if="points && payForm.method === 'points'" class="mt-3 rounded-lg bg-violet-50 px-3 py-2 text-sm text-violet-900">
                Solde du client : <strong>{{ points.balance }} point(s)</strong> ({{ money(points.balance * points.value) }}).
                Payable en points sur cette facture : <strong>{{ money(points.eligible) }}</strong>.
                <button v-if="points.eligible > 0" type="button" class="link ml-1" @click="payForm.amount = Math.min(points.eligible, points.balance * points.value, Number(inv.balance)).toFixed(2)">Utiliser le maximum</button>
            </div>
        </div>
        <div class="mt-4">
            <label class="label" for="pay-ref">Référence <span class="font-normal text-slate-400">(facultatif)</span></label>
            <input id="pay-ref" v-model="payForm.reference" class="input" placeholder="N° de transaction, de chèque…" />
        </div>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="modal = null">Annuler</button>
            <button type="button" class="btn-primary" :disabled="payForm.processing" @click="pay">Enregistrer</button>
        </div>
    </Modal>

    <Modal :show="modal === 'issue'" title="Émettre le document ?" @close="modal = null">
        <p class="text-sm text-slate-600">Le document reçoit son numéro définitif et ne pourra <strong>plus être modifié ni supprimé</strong>. Une erreur se corrigera par une note de crédit.</p>
        <p class="mt-3 text-2xl font-bold">{{ money(document.total_gross) }}</p>
        <label class="mt-4 flex items-center gap-2 text-sm"><input v-model="issueForm.send" type="checkbox" class="rounded border-slate-300 text-brand-600" /> Envoyer ensuite par e-mail au client</label>
        <p v-if="issueForm.errors.invoice" class="mt-2 text-sm text-red-600">{{ issueForm.errors.invoice }}</p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="modal = null">Retour</button>
            <button type="button" class="btn-primary" :disabled="issueForm.processing" @click="issue"><Stamp class="h-4 w-4" /> Émettre</button>
        </div>
    </Modal>

    <Modal :show="modal === 'cancel'" title="Annuler la facture" @close="modal = null">
        <p class="text-sm text-slate-600">Une note de crédit du montant total ({{ money(inv.total_gross) }}) est émise immédiatement. La facture reste dans les registres.</p>
        <label class="label mt-4" for="cancel-reason">Motif</label>
        <input id="cancel-reason" v-model="cancelForm.reason" class="input" placeholder="Erreur de client, doublon…" />
        <p v-if="cancelForm.errors.reason" class="mt-1 text-sm text-red-600">{{ cancelForm.errors.reason }}</p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="modal = null">Retour</button>
            <button type="button" class="btn-danger" :disabled="cancelForm.processing" @click="cancel">Émettre la note de crédit</button>
        </div>
    </Modal>
</template>
