<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { AlertTriangle, MessageSquareText, Send, Settings2, Star } from '@lucide/vue';
import PageHeader from '../../Components/PageHeader.vue';
import Pagination from '../../Components/Pagination.vue';
import EmptyState from '../../Components/EmptyState.vue';
import Modal from '../../Components/Modal.vue';
import Badge from '../../Components/Badge.vue';
import { formatDateTime, useAuth } from '../../Composables/useAuth';

const props = defineProps({ messages: Object, stats: Object, reviews: Array, settings: Object, providers: Object, stores: Array, kinds: Object, filters: Object, canSettings: Boolean });
const { feature } = useAuth();
const statusColor = { sent: 'emerald', queued: 'sky', failed: 'red', pending: 'sky', skipped: 'slate' };
const statusLabel = { sent: 'Envoyé', queued: 'En attente', failed: 'Échec', pending: 'Programmée', skipped: 'Non envoyée' };
const editing = ref(false);
const form = useForm({
    provider: props.settings.provider, account_sid: props.settings.account_sid ?? '', auth_token: '', sms_from: props.settings.sms_from ?? '',
    whatsapp_from: props.settings.whatsapp_from ?? '', channel: props.settings.channel, review_delay_hours: props.settings.review_delay_hours,
    review_interval_days: props.settings.review_interval_days, review_message: props.settings.review_message,
    review_urls: Object.fromEntries(props.stores.map((s) => [s.id, props.settings.review_urls?.[s.id] ?? ''])),
});
const save = () => form.put(route('messages.settings'), { preserveScroll: true, onSuccess: () => { editing.value = false; form.auth_token = ''; } });
const testForm = useForm({ to: '' });
const sendTest = () => testForm.post(route('messages.test'), { preserveScroll: true });
const filter = (kind) => router.get(route('messages.index'), kind ? { kind } : {}, { preserveState: true, replace: true });
</script>

<template>
    <Head title="SMS et avis" />
    <PageHeader title="SMS, WhatsApp et avis" subtitle="Messages « appareil prêt », envois manuels et demandes d'avis Google, uniquement aux clients qui l'ont accepté." :icon="MessageSquareText">
        <button v-if="canSettings" type="button" class="btn-secondary" @click="editing = true"><Settings2 class="h-4 w-4" /> Réglages</button>
    </PageHeader>

    <div v-if="!feature('sms') && !feature('reviews')" class="mb-6 flex items-start gap-3 rounded-xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-600/20"><AlertTriangle class="h-5 w-5" /> Les options « SMS et WhatsApp » et « Demandes d'avis Google » sont désactivées. Activez-les dans Paramètres › Options.</div>
    <div v-else-if="settings.provider === 'log'" class="mb-6 flex items-start gap-3 rounded-xl bg-sky-50 p-4 text-sm text-sky-900 ring-1 ring-sky-600/20"><AlertTriangle class="h-5 w-5" /> Mode test : les SMS sont enregistrés mais pas réellement envoyés. Configurez un fournisseur dans les réglages pour les envoyer.</div>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-5"><div class="text-2xl font-bold">{{ stats.sent_month }}</div><div class="text-sm text-slate-500">messages envoyés ce mois</div></div>
        <div class="card p-5"><div class="text-2xl font-bold" :class="stats.failed_month ? 'text-red-600' : ''">{{ stats.failed_month }}</div><div class="text-sm text-slate-500">échecs ce mois</div></div>
        <div class="card p-5"><div class="text-2xl font-bold">{{ stats.reviews_sent }}</div><div class="text-sm text-slate-500">demandes d'avis ce mois</div></div>
        <div class="card p-5"><div class="text-2xl font-bold">{{ stats.reviews_pending }}</div><div class="text-sm text-slate-500">demandes programmées</div></div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="card overflow-hidden">
                <nav class="flex flex-wrap gap-1 border-b border-slate-100 p-3">
                    <button type="button" class="rounded-lg px-3 py-1.5 text-sm font-medium" :class="!filters.kind ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-50'" @click="filter(null)">Tous</button>
                    <button v-for="(label, k) in kinds" :key="k" type="button" class="rounded-lg px-3 py-1.5 text-sm font-medium" :class="filters.kind === k ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-50'" @click="filter(k)">{{ label }}</button>
                </nav>
                <ul class="divide-y divide-slate-100">
                    <li v-for="m in messages.data" :key="m.id" class="p-4 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2"><Badge :color="statusColor[m.status]">{{ statusLabel[m.status] }}</Badge><span class="text-xs tracking-wide text-slate-500 uppercase">{{ m.channel }} · {{ m.kind_label }}</span></div>
                            <span class="text-xs text-slate-500">{{ formatDateTime(m.created_at) }}<span v-if="m.user"> · {{ m.user }}</span></span>
                        </div>
                        <p class="mt-2 text-slate-800">{{ m.body }}</p>
                        <div class="mt-1 text-xs text-slate-500"><span class="font-mono">{{ m.to }}</span><template v-if="m.customer"> · <Link :href="route('customers.show', m.customer.id)" class="link">{{ m.customer.name }}</Link></template><template v-if="m.ticket"> · <Link :href="route('tickets.show', m.ticket.id)" class="link">{{ m.ticket.number }}</Link></template></div>
                        <p v-if="m.error" class="mt-1 text-xs text-red-600">{{ m.error }}</p>
                    </li>
                </ul>
                <EmptyState v-if="!messages.data.length" :icon="MessageSquareText" title="Aucun message" text="Activez « Prévenir par SMS » sur un statut (Paramètres de l'atelier) ou envoyez un SMS depuis un ticket." />
            </div>
            <Pagination :links="messages.links" />
        </div>
        <aside class="space-y-6">
            <section class="card p-5 text-sm">
                <h2 class="card-title mb-3 flex items-center gap-2"><Star class="h-4 w-4 text-amber-500" /> Demandes d'avis</h2>
                <ul class="divide-y divide-slate-100">
                    <li v-for="r in reviews" :key="r.id" class="flex items-center justify-between gap-2 py-2"><div><Link :href="route('customers.show', r.customer_id)" class="font-medium hover:text-brand-700">{{ r.customer }}</Link><div class="text-xs text-slate-500">{{ r.ticket }} · {{ r.channel }} · {{ formatDateTime(r.send_at) }}</div></div><Badge :color="statusColor[r.status]">{{ statusLabel[r.status] }}</Badge></li>
                    <li v-if="!reviews.length" class="py-2 text-slate-500">Aucune demande. Elles sont programmées automatiquement après chaque retrait.</li>
                </ul>
            </section>
            <section v-if="canSettings && feature('sms')" class="card p-5 text-sm">
                <h2 class="card-title mb-3">Tester l'envoi</h2>
                <div class="flex gap-2"><input v-model="testForm.to" class="input" placeholder="+32 470 12 34 56" aria-label="Numéro de test" /><button type="button" class="btn-secondary" :disabled="!testForm.to || testForm.processing" @click="sendTest"><Send class="h-4 w-4" /></button></div>
                <p v-if="testForm.errors.sms || testForm.errors.to" class="mt-1 text-red-600">{{ testForm.errors.sms || testForm.errors.to }}</p>
            </section>
        </aside>
    </div>

    <Modal :show="editing" title="Réglages SMS, WhatsApp et avis" max-width="max-w-2xl" @close="editing = false">
        <div class="space-y-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="m-prov">Fournisseur</label><select id="m-prov" v-model="form.provider" class="input"><option v-for="(l, k) in providers" :key="k" :value="k">{{ l }}</option></select></div>
                <div><label class="label" for="m-ch">Canal préféré</label><select id="m-ch" v-model="form.channel" class="input"><option value="sms">SMS</option><option value="whatsapp">WhatsApp</option></select></div>
            </div>
            <div v-if="form.provider === 'twilio'" class="grid gap-4 rounded-xl bg-slate-50 p-4 sm:grid-cols-2">
                <div><label class="label" for="m-sid">Account SID</label><input id="m-sid" v-model="form.account_sid" class="input font-mono" autocomplete="off" /><p v-if="form.errors.account_sid" class="mt-1 text-sm text-red-600">{{ form.errors.account_sid }}</p></div>
                <div><label class="label" for="m-tok">Auth token</label><input id="m-tok" v-model="form.auth_token" type="password" class="input font-mono" autocomplete="new-password" :placeholder="settings.has_token ? '•••••••• (enregistré, laisser vide pour conserver)' : ''" /></div>
                <div><label class="label" for="m-from">Expéditeur SMS</label><input id="m-from" v-model="form.sms_from" class="input" placeholder="+3247… ou NomMagasin" /></div>
                <div><label class="label" for="m-wa">Numéro WhatsApp Business</label><input id="m-wa" v-model="form.whatsapp_from" class="input" placeholder="+32…" /><p v-if="form.errors.whatsapp_from" class="mt-1 text-sm text-red-600">{{ form.errors.whatsapp_from }}</p></div>
                <p class="text-xs text-slate-500 sm:col-span-2">Le jeton est chiffré dans la base de données et n'est jamais réaffiché. WhatsApp impose des modèles de messages approuvés pour écrire en premier à un client.</p>
            </div>
            <div>
                <h3 class="mb-2 text-sm font-semibold">Avis Google</h3>
                <div v-for="s in stores" :key="s.id" class="mb-2"><label class="label" :for="`rv-${s.id}`">Lien d'avis — {{ s.name }}</label><input :id="`rv-${s.id}`" v-model="form.review_urls[s.id]" class="input" placeholder="https://g.page/r/…/review" /><p v-if="form.errors[`review_urls.${s.id}`]" class="mt-1 text-sm text-red-600">{{ form.errors[`review_urls.${s.id}`] }}</p></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label" for="rv-d">Délai après le retrait (heures)</label><input id="rv-d" v-model="form.review_delay_hours" inputmode="numeric" class="input" /></div>
                    <div><label class="label" for="rv-i">Au plus une demande tous les (jours)</label><input id="rv-i" v-model="form.review_interval_days" inputmode="numeric" class="input" /></div>
                </div>
                <div class="mt-3"><label class="label" for="rv-m">Message (SMS)</label><textarea id="rv-m" v-model="form.review_message" rows="2" maxlength="320" class="input" /><p class="mt-1 text-xs text-slate-500">Variables : {prenom}, {magasin}, {lien}. Envoyé uniquement aux clients ayant accepté d'être contactés.</p></div>
            </div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="editing = false">Annuler</button><button type="button" class="btn-primary" :disabled="form.processing" @click="save">Enregistrer</button></div>
    </Modal>
</template>
