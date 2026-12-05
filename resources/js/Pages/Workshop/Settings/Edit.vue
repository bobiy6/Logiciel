<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Bell, CheckCircle2, PackageCheck, Pencil, Plus, Star, Trash2, Wrench } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import FormSection from '../../../Components/FormSection.vue';
import TextInput from '../../../Components/TextInput.vue';
import FormField from '../../../Components/FormField.vue';
import Toggle from '../../../Components/Toggle.vue';
import Modal from '../../../Components/Modal.vue';
import StatusPill from '../../../Components/StatusPill.vue';
import { useAuth } from '../../../Composables/useAuth';
import { colorOf } from '../../../Composables/format';

const props = defineProps({ settings: Object, statuses: Array, colors: Array });
const { can, feature } = useAuth();
const form = useForm({ ...props.settings, reminder_days: [...props.settings.reminder_days] });
const remindersText = ref(props.settings.reminder_days.join(', '));
function save() {
    form.reminder_days = remindersText.value.split(/[,;\s]+/).map(Number).filter((n) => n > 0);
    form.put(route('workshop.settings.update'), { preserveScroll: true });
}

const editing = ref(null);
const statusForm = useForm({ name: '', color: 'slate', is_default: false, is_ready: false, is_closed: false, notify_customer: false, customer_message: '', notify_sms: false, sms_message: '' });
function openStatus(s = null) {
    editing.value = s ?? 'new';
    Object.assign(statusForm, s ? { name: s.name, color: s.color, is_default: s.is_default, is_ready: s.is_ready, is_closed: s.is_closed, notify_customer: s.notify_customer, customer_message: s.customer_message ?? '', notify_sms: !!s.notify_sms, sms_message: s.sms_message ?? '' }
        : { name: '', color: 'slate', is_default: false, is_ready: false, is_closed: false, notify_customer: false, customer_message: '', notify_sms: false, sms_message: '' });
    statusForm.clearErrors();
}
function saveStatus() {
    const opts = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    editing.value === 'new' ? statusForm.post(route('workshop.statuses.store'), opts) : statusForm.put(route('workshop.statuses.update', editing.value.id), opts);
}
const move = (s, dir) => router.put(route('workshop.statuses.update', s.id), { ...s, customer_message: s.customer_message ?? '', move: dir }, { preserveScroll: true });
const removeStatus = (s) => window.confirm(`Supprimer le statut « ${s.name} » ?`) && router.delete(route('workshop.statuses.destroy', s.id), { preserveScroll: true });
</script>

<template>
    <Head title="Réglages de l'atelier" />
    <PageHeader title="Réglages de l'atelier" subtitle="Statuts des réparations, garantie, relances et conditions de dépôt." :icon="Wrench" />

    <FormSection title="Statuts des tickets" description="Étapes d'une réparation. Un statut peut prévenir le client automatiquement par e-mail.">
        <template #aside>
            <button v-if="can('ticket_statuses.create')" type="button" class="btn-secondary mt-4" @click="openStatus()"><Plus class="h-4 w-4" /> Nouveau statut</button>
        </template>
        <ul class="-m-6 divide-y divide-slate-100">
            <li v-for="(s, i) in statuses" :key="s.id" class="flex items-center gap-3 px-6 py-3">
                <div class="flex flex-col">
                    <button type="button" class="text-slate-300 hover:text-slate-600 disabled:opacity-30" :disabled="i === 0 || !can('ticket_statuses.update')" aria-label="Monter" @click="move(s, 'up')"><ArrowUp class="h-3.5 w-3.5" /></button>
                    <button type="button" class="text-slate-300 hover:text-slate-600 disabled:opacity-30" :disabled="i === statuses.length - 1 || !can('ticket_statuses.update')" aria-label="Descendre" @click="move(s, 'down')"><ArrowDown class="h-3.5 w-3.5" /></button>
                </div>
                <StatusPill :status="s" />
                <div class="flex flex-1 flex-wrap gap-1.5 text-xs text-slate-500">
                    <span v-if="s.is_default" class="inline-flex items-center gap-1"><Star class="h-3 w-3 text-amber-500" /> Par défaut</span>
                    <span v-if="s.is_ready" class="inline-flex items-center gap-1"><PackageCheck class="h-3 w-3 text-emerald-500" /> Prêt (relances)</span>
                    <span v-if="s.is_closed" class="inline-flex items-center gap-1"><CheckCircle2 class="h-3 w-3 text-violet-500" /> Clôture</span>
                    <span v-if="s.notify_customer" class="inline-flex items-center gap-1"><Bell class="h-3 w-3 text-brand-500" /> E-mail au client</span>
                    <span v-if="s.notify_sms && feature('sms')" class="inline-flex items-center gap-1"><Bell class="h-3 w-3 text-emerald-500" /> SMS</span>
                </div>
                <span class="text-xs text-slate-400">{{ s.tickets_count }} ticket(s)</span>
                <button v-if="can('ticket_statuses.update')" type="button" class="btn-icon" aria-label="Modifier" @click="openStatus(s)"><Pencil class="h-4 w-4" /></button>
                <button v-if="can('ticket_statuses.delete') && !s.tickets_count && !s.is_default" type="button" class="btn-icon hover:bg-red-50 hover:text-red-600" aria-label="Supprimer" @click="removeStatus(s)"><Trash2 class="h-4 w-4" /></button>
            </li>
        </ul>
    </FormSection>

    <form @submit.prevent="save">
        <FormSection title="Garantie et relances" description="La garantie démarre à la restitution. Les relances partent si l'appareil est prêt mais pas récupéré.">
            <fieldset :disabled="!can('settings.update')" class="space-y-5">
                <div class="grid gap-5 sm:grid-cols-3">
                    <TextInput id="warranty_days" v-model="form.warranty_days" type="number" label="Garantie (jours)" help="0 = pas de garantie" :error="form.errors.warranty_days" />
                    <TextInput id="default_due_days" v-model="form.default_due_days" type="number" label="Délai par défaut (jours ouvrés)" :error="form.errors.default_due_days" />
                    <TextInput id="abandon_days" v-model="form.abandon_days" type="number" label="Abandon après (jours)" help="Mentionné dans la dernière relance" :error="form.errors.abandon_days" />
                </div>
                <FormField id="reminders" label="Relances après (jours)" help="Ex. : 30, 60, 90" :error="form.errors.reminder_days">
                    <input id="reminders" v-model="remindersText" class="input" />
                </FormField>
            </fieldset>
        </FormSection>
        <FormSection title="Conditions de dépôt" description="Texte imprimé sur le bon de dépôt et affiché au client avant sa signature.">
            <fieldset :disabled="!can('settings.update')">
                <textarea v-model="form.intake_terms" rows="6" class="input" aria-label="Conditions de dépôt" />
            </fieldset>
        </FormSection>
        <div v-if="can('settings.update')" class="flex justify-end"><button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button></div>
    </form>

    <Modal :show="!!editing" :title="editing === 'new' ? 'Nouveau statut' : 'Modifier le statut'" max-width="max-w-xl" @close="editing = null">
        <div class="space-y-5">
            <TextInput id="s_name" v-model="statusForm.name" label="Nom" required :error="statusForm.errors.name" />
            <div>
                <div class="label">Couleur</div>
                <div class="flex flex-wrap gap-2">
                    <button v-for="c in colors" :key="c" type="button" class="h-8 w-8 rounded-full ring-2 ring-offset-2 transition" :class="[colorOf(c).dot, statusForm.color === c ? 'ring-slate-900' : 'ring-transparent']" :aria-label="c" @click="statusForm.color = c" />
                </div>
            </div>
            <Toggle v-model="statusForm.is_default" label="Statut par défaut" description="Attribué à chaque nouveau ticket." />
            <Toggle v-model="statusForm.is_ready" label="Appareil prêt à récupérer" description="Déclenche les relances si le client ne vient pas." />
            <Toggle v-model="statusForm.is_closed" label="Clôture le ticket" description="Efface le code de déverrouillage. Le premier statut de clôture sert à la restitution." />
            <Toggle v-model="statusForm.notify_customer" label="Prévenir le client par e-mail" />
            <FormField v-if="statusForm.notify_customer" id="s_msg" label="Message envoyé au client">
                <textarea id="s_msg" v-model="statusForm.customer_message" rows="3" class="input" />
            </FormField>
            <template v-if="feature('sms')">
                <Toggle v-model="statusForm.notify_sms" label="Prévenir le client par SMS / WhatsApp" description="Uniquement si le client a accepté d'être contacté par SMS." />
                <FormField v-if="statusForm.notify_sms" id="s_sms" label="Texte du SMS (160 caractères conseillés)">
                    <textarea id="s_sms" v-model="statusForm.sms_message" rows="2" maxlength="320" class="input" placeholder="Bonjour {prenom}, votre {appareil} est prêt. {magasin}" />
                    <p class="mt-1 text-xs text-slate-500">{{ statusForm.sms_message.length }} caractère(s). Variables : {prenom}, {appareil}, {numero}, {statut}, {magasin}, {lien}.</p>
                </FormField>
            </template>
        </div>
        <template #footer>
            <button type="button" class="btn-secondary" @click="editing = null">Annuler</button>
            <button type="button" class="btn-primary" :disabled="statusForm.processing" @click="saveStatus">Enregistrer</button>
        </template>
    </Modal>
</template>
