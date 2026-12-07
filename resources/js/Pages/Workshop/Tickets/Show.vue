<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle, Camera, CheckCircle2, Clock, Copy, Eye, ExternalLink, KeyRound, Lock, Mail, MessageSquare, PackageCheck,
    Pause, Pencil, Phone, Play, Printer, ShieldCheck, Smartphone, StickyNote, Trash2, User, X,
} from '@lucide/vue';
import Avatar from '../../../Components/Avatar.vue';
import Badge from '../../../Components/Badge.vue';
import StatusPill from '../../../Components/StatusPill.vue';
import Modal from '../../../Components/Modal.vue';
import SignaturePad from '../../../Components/SignaturePad.vue';
import ChecklistEditor from '../../../Components/ChecklistEditor.vue';
import Toggle from '../../../Components/Toggle.vue';
import SalesDocumentsCard from '../../../Components/SalesDocumentsCard.vue';
import TicketPartsCard from '../../../Components/TicketPartsCard.vue';
import TicketContractCard from '../../../Components/TicketContractCard.vue';
import TicketSmsCard from '../../../Components/TicketSmsCard.vue';
import { formatDateTime, useAuth } from '../../../Composables/useAuth';
import { api } from '../../../Composables/api';
import { colorOf, date, duration, money, priorityStyles, relative } from '../../../Composables/format';

const props = defineProps({
    ticket: Object, device: Object, notes: Array, history: Array, attachments: Array, time: Object,
    statuses: Array, technicians: Array, priorities: Object, unlockTypes: Object, checklistStates: Object,
    documents: { type: Object, default: null },
    parts: { type: Array, default: null },
    contracts: { type: Object, default: null },
    messages: { type: Object, default: null },
});
const { can } = useAuth();
const t = computed(() => props.ticket);
const closed = computed(() => !!t.value.closed_at);

// Statut
const pendingStatus = ref(null);
const statusForm = useForm({ status_id: null, notify: false });
function askStatus(s) {
    if (s.id === t.value.status_id || !can('tickets.change_status')) return;
    pendingStatus.value = s;
    statusForm.status_id = s.id;
    statusForm.notify = s.notify_customer && !s.is_closed;
}
const confirmStatus = () => statusForm.post(route('tickets.status', t.value.id), { preserveScroll: true, onSuccess: () => (pendingStatus.value = null) });

// Restitution
// « Remettre au client » depuis le tableau de bord ouvre directement la restitution (?pickup=1).
const pickupOpen = ref(typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('pickup') === '1' && !t.value.closed_at);
const pickupForm = useForm({ signature: null });
const doPickup = () => pickupForm.post(route('tickets.pickup', t.value.id), { preserveScroll: true, onSuccess: () => (pickupOpen.value = false) });

// Signature de dépôt
const signOpen = ref(false);
const signForm = useForm({ signature: null });
const doSign = () => signForm.post(route('tickets.signature', t.value.id), { preserveScroll: true, onSuccess: () => (signOpen.value = false) });

// Code de déverrouillage
const unlock = ref(null);
async function reveal() {
    unlock.value = await api(route('tickets.unlock', t.value.id), { method: 'POST' });
    setTimeout(() => (unlock.value = null), 30000);
}

// Fil de discussion
const noteForm = useForm({ type: can('tickets.internal_notes') ? 'internal' : 'to_customer', body: '' });
const sendNote = () => noteForm.post(route('tickets.notes.store', t.value.id), { preserveScroll: true, onSuccess: () => noteForm.reset('body') });
const noteStyle = {
    internal: ['bg-amber-50 ring-amber-200', 'Note interne', StickyNote, 'text-amber-600'],
    to_customer: ['bg-brand-50 ring-brand-200', 'Message au client', Mail, 'text-brand-600'],
    from_customer: ['bg-emerald-50 ring-emerald-200', 'Message du client', MessageSquare, 'text-emerald-600'],
    system: ['bg-slate-50 ring-slate-200', 'Système', Clock, 'text-slate-500'],
};

// Édition rapide
const editForm = useForm({ diagnosis: t.value.diagnosis ?? '', problem: t.value.problem, estimated_price: t.value.estimated_price ?? '', deposit_amount: t.value.deposit_amount ?? '', due_at: t.value.due_at?.slice(0, 10) ?? '', priority: t.value.priority, accessories: t.value.accessories ?? '' });
const editing = ref(false);
const saveEdit = () => editForm.put(route('tickets.update', t.value.id), { preserveScroll: true, onSuccess: () => (editing.value = false) });
const diagnosisForm = useForm({ diagnosis: t.value.diagnosis ?? '' });
const saveDiagnosis = () => diagnosisForm.put(route('tickets.update', t.value.id), { preserveScroll: true });
const assign = (e) => router.put(route('tickets.update', t.value.id), { assigned_to: e.target.value ? Number(e.target.value) : null }, { preserveScroll: true });

const checklist = ref(JSON.parse(JSON.stringify(t.value.checklist ?? [])));
const checklistEditing = ref(false);
const saveChecklist = () => router.put(route('tickets.update', t.value.id), { checklist: checklist.value }, { preserveScroll: true, onSuccess: () => (checklistEditing.value = false) });
const defects = computed(() => (t.value.checklist ?? []).filter((i) => i.state === 'ko').length);

// Photos
const uploadForm = useForm({ files: [], kind: 'photo' });
function upload(e) {
    uploadForm.files = [...e.target.files];
    uploadForm.post(route('tickets.attachments.store', t.value.id), { preserveScroll: true, forceFormData: true, onFinish: () => (e.target.value = '') });
}
const viewer = ref(null);
const removeAttachment = (a) => window.confirm('Supprimer ce fichier ?') && router.delete(route('attachments.destroy', a.id), { preserveScroll: true });

// Temps
const manualMinutes = ref('');
const addTime = () => router.post(route('tickets.time.store', t.value.id), { minutes: Number(manualMinutes.value) }, { preserveScroll: true, onSuccess: () => (manualMinutes.value = '') });

const copied = ref(false);
function copyPortal() {
    navigator.clipboard?.writeText(t.value.portal_url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
}
const remove = () => window.confirm(`Supprimer le ticket ${t.value.number} ?`) && router.delete(route('tickets.destroy', t.value.id));
</script>

<template>
    <Head :title="`Ticket ${ticket.number}`" />

    <!-- En-tête -->
    <div class="mb-6 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="font-mono text-2xl font-bold tracking-tight text-slate-900">{{ ticket.number }}</h1>
                <StatusPill :status="ticket.status" size="lg" />
                <span v-if="ticket.priority !== 'normal'" class="rounded-md px-2 py-0.5 text-xs font-semibold uppercase ring-1 ring-inset" :class="priorityStyles[ticket.priority]">{{ priorities[ticket.priority] }}</span>
                <Badge v-if="ticket.is_warranty" color="emerald"><ShieldCheck class="h-3 w-3" /> Retour sous garantie<template v-if="ticket.warranty_parent"> ({{ ticket.warranty_parent.number }})</template></Badge>
                <Badge v-if="ticket.is_overdue" color="red"><AlertTriangle class="h-3 w-3" /> En retard</Badge>
            </div>
            <p class="mt-1 text-sm text-slate-500">Déposé {{ relative(ticket.created_at) }} · {{ formatDateTime(ticket.created_at) }} · {{ ticket.store?.name }}<template v-if="ticket.creator"> · par {{ ticket.creator.name }}</template></p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button v-if="can('tickets.delete')" type="button" class="btn-secondary" title="Supprimer" @click="remove"><Trash2 class="h-4 w-4" /></button>
            <a :href="route('tickets.print', ticket.id)" target="_blank" class="btn-secondary"><Printer class="h-4 w-4" /> Bon de dépôt</a>
            <button v-if="!closed && can('tickets.change_status')" type="button" class="btn-primary bg-emerald-600 hover:bg-emerald-700" @click="pickupOpen = true"><PackageCheck class="h-4 w-4" /> Restituer l'appareil</button>
        </div>
    </div>

    <!-- Barre des statuts -->
    <div class="card mb-6 overflow-x-auto p-2">
        <div class="flex min-w-max gap-1">
            <button v-for="s in statuses" :key="s.id" type="button" class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium transition"
                :class="s.id === ticket.status_id ? [colorOf(s.color).pill, 'ring-1 ring-inset'] : can('tickets.change_status') ? 'text-slate-500 hover:bg-slate-100 hover:text-slate-800' : 'cursor-default text-slate-400'"
                @click="askStatus(s)">
                <span class="h-2 w-2 rounded-full" :class="colorOf(s.color).dot" />{{ s.name }}
            </button>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <!-- Colonne principale -->
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Panne et diagnostic</h2>
                    <button v-if="can('tickets.update')" type="button" class="btn-icon" aria-label="Modifier" @click="editing = true"><Pencil class="h-4 w-4" /></button>
                </div>
                <div class="space-y-5 p-6">
                    <div>
                        <div class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Panne décrite par le client</div>
                        <p class="mt-1 whitespace-pre-line text-slate-800">{{ ticket.problem }}</p>
                    </div>
                    <div v-if="ticket.accessories">
                        <div class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Accessoires laissés</div>
                        <p class="mt-1 text-slate-800">{{ ticket.accessories }}</p>
                    </div>
                    <div>
                        <div class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Diagnostic du technicien</div>
                        <textarea v-if="can('tickets.update')" v-model="diagnosisForm.diagnosis" rows="3" class="input mt-1.5" placeholder="Cause de la panne, pièces à remplacer, travail effectué…" />
                        <p v-else class="mt-1 whitespace-pre-line text-slate-800">{{ ticket.diagnosis || '—' }}</p>
                        <div v-if="diagnosisForm.isDirty" class="mt-2 flex justify-end"><button type="button" class="btn-primary" :disabled="diagnosisForm.processing" @click="saveDiagnosis">Enregistrer le diagnostic</button></div>
                    </div>
                </div>
            </section>

            <section v-if="ticket.checklist?.length" class="card">
                <div class="card-header">
                    <h2 class="card-title">État à l'arrivée <Badge v-if="defects" color="red" class="ml-2">{{ defects }} défaut(s)</Badge></h2>
                    <button v-if="can('tickets.update') && !checklistEditing" type="button" class="btn-icon" aria-label="Modifier" @click="checklistEditing = true"><Pencil class="h-4 w-4" /></button>
                </div>
                <div class="p-6">
                    <ChecklistEditor v-model="checklist" :states="checklistStates" :readonly="!checklistEditing" />
                    <div v-if="checklistEditing" class="mt-4 flex justify-end gap-2">
                        <button type="button" class="btn-secondary" @click="checklistEditing = false; checklist = JSON.parse(JSON.stringify(ticket.checklist))">Annuler</button>
                        <button type="button" class="btn-primary" @click="saveChecklist">Enregistrer</button>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Photos et documents <span class="ml-1 text-sm font-normal text-slate-400">{{ attachments.length }}</span></h2>
                    <label v-if="can('tickets.update')" class="btn-secondary cursor-pointer"><Camera class="h-4 w-4" /> Ajouter<input type="file" accept="image/*,application/pdf" capture="environment" multiple class="sr-only" @change="upload" /></label>
                </div>
                <div v-if="attachments.length" class="grid grid-cols-3 gap-3 p-6 sm:grid-cols-4 lg:grid-cols-5">
                    <div v-for="a in attachments" :key="a.id" class="group relative aspect-square overflow-hidden rounded-xl bg-slate-100 ring-1 ring-slate-200">
                        <button v-if="a.is_image" type="button" class="h-full w-full" @click="viewer = a"><img :src="a.url" :alt="a.name" class="h-full w-full object-cover transition group-hover:scale-105" loading="lazy" /></button>
                        <a v-else :href="a.url" target="_blank" class="flex h-full w-full flex-col items-center justify-center p-2 text-center text-xs text-slate-600">📄<span class="mt-1 line-clamp-2">{{ a.name }}</span></a>
                        <span class="absolute bottom-1 left-1 rounded bg-slate-900/70 px-1.5 py-0.5 text-[10px] font-medium text-white">{{ a.kind_label }}</span>
                        <button v-if="can('tickets.update')" type="button" class="absolute top-1 right-1 hidden rounded-full bg-slate-900/70 p-1 text-white group-hover:block" aria-label="Supprimer" @click="removeAttachment(a)"><X class="h-3 w-3" /></button>
                    </div>
                </div>
                <p v-else class="px-6 py-8 text-center text-sm text-slate-500">Aucune photo. Ajoutez des photos de l'appareil depuis la tablette ou le téléphone.</p>
            </section>

            <section class="card">
                <div class="card-header"><h2 class="card-title">Suivi et messages</h2></div>
                <form v-if="can('tickets.update') || can('tickets.internal_notes')" class="border-b border-slate-100 p-6" @submit.prevent="sendNote">
                    <div class="mb-3 inline-flex overflow-hidden rounded-lg ring-1 ring-slate-200">
                        <button v-if="can('tickets.internal_notes')" type="button" class="flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium" :class="noteForm.type === 'internal' ? 'bg-amber-500 text-white' : 'bg-white text-slate-600'" @click="noteForm.type = 'internal'"><StickyNote class="h-4 w-4" /> Note interne</button>
                        <button v-if="can('tickets.update')" type="button" class="flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium" :class="noteForm.type === 'to_customer' ? 'bg-brand-600 text-white' : 'bg-white text-slate-600'" @click="noteForm.type = 'to_customer'"><Mail class="h-4 w-4" /> Message au client</button>
                    </div>
                    <textarea v-model="noteForm.body" rows="3" class="input" :placeholder="noteForm.type === 'internal' ? 'Visible uniquement par l\'équipe…' : 'Envoyé par e-mail au client et visible sur son portail…'" />
                    <p v-if="noteForm.errors.body" class="mt-1 text-sm text-red-600">{{ noteForm.errors.body }}</p>
                    <div class="mt-3 flex justify-end"><button type="submit" class="btn-primary" :disabled="!noteForm.body.trim() || noteForm.processing">{{ noteForm.type === 'internal' ? 'Ajouter la note' : 'Envoyer au client' }}</button></div>
                </form>
                <ul class="space-y-3 p-6">
                    <li v-for="n in notes" :key="n.id" class="rounded-xl p-4 ring-1" :class="noteStyle[n.type][0]">
                        <div class="mb-1 flex flex-wrap items-center gap-2 text-xs">
                            <component :is="noteStyle[n.type][2]" class="h-3.5 w-3.5" :class="noteStyle[n.type][3]" />
                            <span class="font-semibold text-slate-700">{{ noteStyle[n.type][1] }}</span>
                            <span class="text-slate-500">· {{ n.user?.name ?? n.author_name ?? 'Système' }} · {{ formatDateTime(n.created_at) }}</span>
                            <Badge v-if="n.emailed_at" color="brand" class="ml-auto"><Mail class="h-3 w-3" /> Envoyé par e-mail</Badge>
                        </div>
                        <p class="text-sm whitespace-pre-line text-slate-800">{{ n.body }}</p>
                    </li>
                    <li v-if="!notes.length" class="py-4 text-center text-sm text-slate-500">Aucun message pour l'instant.</li>
                </ul>
            </section>
        </div>

        <!-- Colonne latérale -->
        <aside class="space-y-6">
            <section class="card p-5">
                <div class="mb-3 text-xs font-semibold tracking-wide text-slate-500 uppercase">Client</div>
                <Link :href="route('customers.show', ticket.customer.id)" class="flex items-center gap-3">
                    <Avatar :name="ticket.customer.display_name" />
                    <span class="font-semibold text-slate-900 hover:text-brand-700">{{ ticket.customer.display_name }}</span>
                </Link>
                <div class="mt-3 space-y-1.5 text-sm">
                    <a v-if="ticket.customer.phone || ticket.customer.mobile" :href="`tel:${ticket.customer.phone || ticket.customer.mobile}`" class="flex items-center gap-2 text-slate-700 hover:text-brand-700"><Phone class="h-4 w-4 text-slate-400" />{{ ticket.customer.phone || ticket.customer.mobile }}</a>
                    <a v-if="ticket.customer.email" :href="`mailto:${ticket.customer.email}`" class="flex items-center gap-2 truncate text-slate-700 hover:text-brand-700"><Mail class="h-4 w-4 text-slate-400" />{{ ticket.customer.email }}</a>
                    <p v-if="!ticket.customer.accepts_email" class="text-xs text-amber-700">Le client refuse les e-mails : prévenez-le par téléphone.</p>
                </div>
                <p v-if="ticket.customer_notes" class="mt-3 rounded-lg bg-amber-50 p-3 text-xs whitespace-pre-line text-amber-900">{{ ticket.customer_notes }}</p>
            </section>

            <section class="card p-5">
                <div class="mb-3 text-xs font-semibold tracking-wide text-slate-500 uppercase">Appareil</div>
                <Link :href="route('devices.show', device.id)" class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-100 text-slate-500"><Smartphone class="h-5 w-5" /></div>
                    <div><div class="font-semibold text-slate-900">{{ device.label }}</div><div class="text-xs text-slate-500">{{ device.type_label }}</div></div>
                </Link>
                <dl class="mt-3 space-y-1 text-sm">
                    <div v-if="device.serial_number" class="flex justify-between gap-2"><dt class="text-slate-500">N° série</dt><dd class="font-mono text-slate-800">{{ device.serial_number }}</dd></div>
                    <div v-if="device.imei" class="flex justify-between gap-2"><dt class="text-slate-500">IMEI</dt><dd class="font-mono text-slate-800">{{ device.imei }}</dd></div>
                </dl>
                <div v-if="ticket.has_unlock_code" class="mt-4 rounded-xl bg-slate-900 p-4 text-white">
                    <div class="flex items-center justify-between gap-2">
                        <span class="flex items-center gap-2 text-sm font-medium"><KeyRound class="h-4 w-4 text-brand-300" /> {{ unlockTypes[ticket.unlock_type] }}</span>
                        <button v-if="can('devices.view_secret') && !unlock" type="button" class="inline-flex items-center gap-1 rounded-md bg-white/10 px-2.5 py-1 text-xs font-medium hover:bg-white/20" @click="reveal"><Eye class="h-3.5 w-3.5" /> Afficher</button>
                        <Lock v-else-if="!can('devices.view_secret')" class="h-4 w-4 text-slate-400" />
                    </div>
                    <div v-if="unlock" class="mt-2 font-mono text-2xl font-bold tracking-widest">{{ unlock.code }}</div>
                    <p class="mt-2 text-[11px] text-slate-400">{{ unlock ? 'Masqué dans 30 secondes. Consultation enregistrée.' : 'Chiffré · effacé à la clôture' }}</p>
                </div>
            </section>

            <section class="card p-5">
                <div class="mb-3 text-xs font-semibold tracking-wide text-slate-500 uppercase">Informations</div>
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">Prix estimé</dt><dd class="font-semibold text-slate-900">{{ money(ticket.estimated_price) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">Acompte</dt><dd class="text-slate-800">{{ money(ticket.deposit_amount) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-slate-500">Date prévue</dt><dd :class="ticket.is_overdue ? 'font-semibold text-red-600' : 'text-slate-800'">{{ date(ticket.due_at) }}</dd></div>
                    <div v-if="ticket.picked_up_at" class="flex justify-between gap-2"><dt class="text-slate-500">Restitué le</dt><dd class="text-slate-800">{{ formatDateTime(ticket.picked_up_at) }}</dd></div>
                    <div v-if="ticket.warranty_until" class="flex justify-between gap-2"><dt class="text-slate-500">Garantie</dt><dd class="font-medium text-emerald-700">jusqu'au {{ date(ticket.warranty_until) }}</dd></div>
                    <div class="border-t border-slate-100 pt-3">
                        <dt class="mb-1.5 text-slate-500">Technicien</dt>
                        <select v-if="can('tickets.assign')" class="input" :value="ticket.assigned_to ?? ''" @change="assign"><option value="">Non assigné</option><option v-for="u in technicians" :key="u.id" :value="u.id">{{ u.name }}</option></select>
                        <dd v-else class="flex items-center gap-2"><User class="h-4 w-4 text-slate-400" />{{ ticket.assignee?.name ?? 'Non assigné' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="card p-5">
                <div class="mb-3 flex items-center justify-between">
                    <span class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Temps passé</span>
                    <span class="font-mono text-sm font-semibold text-slate-900">{{ duration(time.total_minutes) }}</span>
                </div>
                <template v-if="can('tickets.update') && !closed">
                    <button v-if="!time.running" type="button" class="btn-secondary w-full" @click="router.post(route('tickets.timer.start', ticket.id), {}, { preserveScroll: true })"><Play class="h-4 w-4 text-emerald-600" /> Démarrer le chronomètre</button>
                    <button v-else type="button" class="btn w-full bg-red-50 text-red-700 ring-1 ring-red-200 hover:bg-red-100" @click="router.post(route('tickets.timer.stop', ticket.id), {}, { preserveScroll: true })"><Pause class="h-4 w-4" /> Arrêter (démarré {{ relative(time.running.started_at) }})</button>
                    <form class="mt-2 flex gap-2" @submit.prevent="addTime">
                        <input v-model="manualMinutes" type="number" min="1" class="input" placeholder="Minutes" aria-label="Minutes" />
                        <button type="submit" class="btn-secondary" :disabled="!manualMinutes">Ajouter</button>
                    </form>
                </template>
                <ul v-if="time.entries.length" class="mt-3 space-y-1.5 text-xs">
                    <li v-for="e in time.entries" :key="e.id" class="flex justify-between gap-2 text-slate-600">
                        <span>{{ e.user?.name }} · {{ date(e.started_at) }}</span>
                        <span class="font-mono">{{ e.ended_at ? duration(e.minutes) : 'en cours…' }}</span>
                    </li>
                </ul>
            </section>

            <section class="card p-5">
                <div class="mb-3 text-xs font-semibold tracking-wide text-slate-500 uppercase">Signatures</div>
                <div class="space-y-3">
                    <div>
                        <div class="mb-1 text-sm text-slate-600">Dépôt</div>
                        <img v-if="ticket.has_intake_signature" :src="route('tickets.signature.show', [ticket.id, 'intake'])" alt="Signature de dépôt" class="paper h-20 rounded-lg bg-white ring-1 ring-slate-200" />
                        <button v-else-if="can('tickets.update')" type="button" class="btn-secondary w-full" @click="signOpen = true"><Pencil class="h-4 w-4" /> Faire signer le client</button>
                        <span v-else class="text-sm text-slate-400">Non signée</span>
                    </div>
                    <div v-if="ticket.picked_up_at">
                        <div class="mb-1 text-sm text-slate-600">Restitution · {{ formatDateTime(ticket.picked_up_at) }}</div>
                        <img v-if="ticket.has_pickup_signature" :src="route('tickets.signature.show', [ticket.id, 'pickup'])" alt="Signature de restitution" class="paper h-20 rounded-lg bg-white ring-1 ring-slate-200" />
                        <span v-else class="text-sm text-slate-400">Sans signature</span>
                    </div>
                </div>
            </section>

            <TicketSmsCard v-if="messages" :messages="messages" :ticket-id="ticket.id" />
            <TicketContractCard v-if="contracts" :contracts="contracts" :ticket-id="ticket.id" :can-update="can('tickets.update') && !closed" />
            <TicketPartsCard v-if="parts" :parts="parts" :ticket-id="ticket.id" :closed="closed" />

            <SalesDocumentsCard v-if="documents" :documents="documents" :ticket-id="ticket.id" />

            <section v-if="ticket.portal_url" class="card p-5">
                <div class="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">Portail client</div>
                <p class="mb-3 text-sm text-slate-600">Le client suit sa réparation avec ce lien (aussi dans le QR code du bon de dépôt).</p>
                <div class="flex gap-2">
                    <button type="button" class="btn-secondary flex-1" @click="copyPortal"><component :is="copied ? CheckCircle2 : Copy" class="h-4 w-4" /> {{ copied ? 'Copié' : 'Copier le lien' }}</button>
                    <a :href="ticket.portal_url" target="_blank" class="btn-secondary" aria-label="Ouvrir"><ExternalLink class="h-4 w-4" /></a>
                </div>
            </section>

            <section class="card p-5">
                <div class="mb-3 text-xs font-semibold tracking-wide text-slate-500 uppercase">Historique</div>
                <ol class="space-y-3">
                    <li v-for="h in history" :key="h.id" class="flex gap-3 text-sm">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" :class="colorOf(h.to_status?.color).dot" />
                        <div>
                            <div class="font-medium text-slate-800">{{ h.to_status?.name }} <Mail v-if="h.customer_notified" class="inline h-3.5 w-3.5 text-brand-500" title="Client prévenu" /></div>
                            <div class="text-xs text-slate-500">{{ formatDateTime(h.created_at) }}<template v-if="h.user"> · {{ h.user.name }}</template></div>
                        </div>
                    </li>
                </ol>
            </section>
        </aside>
    </div>

    <!-- Fenêtres -->
    <Modal :show="!!pendingStatus" title="Changer le statut" @close="pendingStatus = null">
        <p class="text-sm text-slate-600">Passer le ticket au statut <StatusPill :status="pendingStatus" /> ?</p>
        <div v-if="pendingStatus && !pendingStatus.is_closed" class="mt-5 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
            <Toggle v-model="statusForm.notify" label="Prévenir le client par e-mail" :description="ticket.customer.email && ticket.customer.accepts_email ? ticket.customer.email : 'Pas d\'e-mail utilisable pour ce client.'" :disabled="!ticket.customer.email || !ticket.customer.accepts_email" />
        </div>
        <p v-if="pendingStatus?.is_closed" class="mt-4 text-sm text-amber-700">Le ticket sera clôturé et le code de déverrouillage effacé.</p>
        <template #footer>
            <button type="button" class="btn-secondary" @click="pendingStatus = null">Annuler</button>
            <button type="button" class="btn-primary" :disabled="statusForm.processing" @click="confirmStatus">Confirmer</button>
        </template>
    </Modal>

    <Modal :show="pickupOpen" title="Restitution de l'appareil" max-width="max-w-xl" @close="pickupOpen = false">
        <div class="mb-4 rounded-xl bg-slate-50 p-4 text-sm text-slate-700 ring-1 ring-slate-200">
            <strong>{{ device.label }}</strong> rendu à <strong>{{ ticket.customer.display_name }}</strong>.
            La garantie de réparation démarre aujourd'hui et le code de déverrouillage sera effacé.
        </div>
        <SignaturePad v-model="pickupForm.signature" label="Signature du client (facultatif)" />
        <template #footer>
            <button type="button" class="btn-secondary" @click="pickupOpen = false">Annuler</button>
            <button type="button" class="btn-primary bg-emerald-600 hover:bg-emerald-700" :disabled="pickupForm.processing" @click="doPickup"><PackageCheck class="h-4 w-4" /> Confirmer la restitution</button>
        </template>
    </Modal>

    <Modal :show="signOpen" title="Signature de dépôt" max-width="max-w-xl" @close="signOpen = false">
        <SignaturePad v-model="signForm.signature" />
        <template #footer>
            <button type="button" class="btn-secondary" @click="signOpen = false">Annuler</button>
            <button type="button" class="btn-primary" :disabled="!signForm.signature || signForm.processing" @click="doSign">Enregistrer</button>
        </template>
    </Modal>

    <Modal :show="editing" title="Modifier le ticket" max-width="max-w-2xl" @close="editing = false">
        <div class="space-y-4">
            <div><label class="label" for="e_problem">Panne</label><textarea id="e_problem" v-model="editForm.problem" rows="3" class="input" /></div>
            <div><label class="label" for="e_acc">Accessoires</label><input id="e_acc" v-model="editForm.accessories" class="input" /></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="e_price">Prix estimé (€)</label><input id="e_price" v-model="editForm.estimated_price" type="number" step="0.01" class="input" /></div>
                <div><label class="label" for="e_dep">Acompte (€)</label><input id="e_dep" v-model="editForm.deposit_amount" type="number" step="0.01" class="input" /></div>
                <div><label class="label" for="e_due">Date prévue</label><input id="e_due" v-model="editForm.due_at" type="date" class="input" /></div>
                <div><label class="label" for="e_prio">Priorité</label><select id="e_prio" v-model="editForm.priority" class="input"><option v-for="(l, k) in priorities" :key="k" :value="k">{{ l }}</option></select></div>
            </div>
        </div>
        <template #footer>
            <button type="button" class="btn-secondary" @click="editing = false">Annuler</button>
            <button type="button" class="btn-primary" :disabled="editForm.processing" @click="saveEdit">Enregistrer</button>
        </template>
    </Modal>

    <Teleport to="body">
        <div v-if="viewer" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/90 p-4" @click="viewer = null">
            <img :src="viewer.url" :alt="viewer.name" class="max-h-full max-w-full rounded-lg" />
            <button type="button" class="absolute top-4 right-4 rounded-full bg-white/10 p-2 text-white" aria-label="Fermer"><X class="h-6 w-6" /></button>
        </div>
    </Teleport>
</template>
