<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { MessageSquareText, Send } from '@lucide/vue';
import Badge from './Badge.vue';
import { formatDateTime } from '../Composables/useAuth';

/** SMS / WhatsApp d'un ticket : historique et envoi manuel. */
const props = defineProps({ messages: Object, ticketId: Number });
const v = props.messages.vars;
const templates = [
    { label: 'Prêt', text: `Bonjour ${v.prenom}, votre ${v.appareil} est prêt. Vous pouvez venir le récupérer. ${v.magasin}` },
    { label: 'Devis', text: `Bonjour ${v.prenom}, le devis de votre réparation ${v.numero} est disponible : ${v.lien} — ${v.magasin}` },
    { label: 'Pièce', text: `Bonjour ${v.prenom}, la pièce pour votre ${v.appareil} est commandée. Nous vous prévenons dès réception. ${v.magasin}` },
];
const form = useForm({ body: '', channel: null });
const open = ref(false);
const send = () => form.post(route('tickets.sms', props.ticketId), { preserveScroll: true, onSuccess: () => { form.reset(); open.value = false; } });
const color = { sent: 'emerald', queued: 'sky', failed: 'red' };
</script>

<template>
    <section class="card p-5 text-sm">
        <div class="mb-3 flex items-center justify-between">
            <div class="flex items-center gap-2 text-xs font-semibold tracking-wide text-slate-500 uppercase"><MessageSquareText class="h-4 w-4" /> SMS</div>
            <button v-if="messages.canSend && messages.canText" type="button" class="btn-icon" aria-label="Envoyer un SMS" title="Envoyer un SMS" @click="open = !open"><Send class="h-4 w-4" /></button>
        </div>
        <p v-if="!messages.canText" class="mb-2 text-xs text-slate-500">{{ messages.consent ? 'Pas de numéro mobile valide.' : 'Le client n\'a pas accepté les SMS.' }}</p>
        <div v-if="open" class="mb-3 space-y-2">
            <div class="flex flex-wrap gap-1"><button v-for="t in templates" :key="t.label" type="button" class="rounded-md bg-slate-100 px-2 py-1 text-xs hover:bg-slate-200" @click="form.body = t.text">{{ t.label }}</button></div>
            <textarea v-model="form.body" rows="3" maxlength="640" class="input" :aria-label="`Message vers ${messages.to}`" />
            <div class="flex items-center justify-between text-xs text-slate-500"><span>{{ messages.to }} · {{ form.body.length }} car.</span><button type="button" class="btn-primary" :disabled="!form.body || form.processing" @click="send">Envoyer</button></div>
            <p v-if="form.errors.sms || form.errors.body" class="text-xs text-red-600">{{ form.errors.sms || form.errors.body }}</p>
        </div>
        <ul v-if="messages.items.length" class="divide-y divide-slate-100">
            <li v-for="m in messages.items" :key="m.id" class="py-2"><div class="flex items-center justify-between"><Badge :color="color[m.status]">{{ m.channel }}</Badge><span class="text-xs text-slate-400">{{ formatDateTime(m.created_at) }}</span></div><p class="mt-1 text-slate-700">{{ m.body }}</p><p v-if="m.error" class="text-xs text-red-600">{{ m.error }}</p></li>
        </ul>
        <p v-else-if="messages.canText" class="text-slate-500">Aucun SMS envoyé.</p>
    </section>
</template>
