<script setup>
import { computed } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { CheckCircle2, Clock, FileText, Receipt, MapPin, MessageSquare, PackageCheck, Phone, Send, ShieldCheck, Smartphone, Wrench, Coins, FileSignature } from '@lucide/vue';
import { colorOf, date, money } from '../../Composables/format';
import { formatDateTime } from '../../Composables/useAuth';
import { hours } from '../../Composables/contracts';

const props = defineProps({ ticket: Object, history: Array, messages: Array, store: Object, documents: Object, account: { type: Object, default: null }, bookingUrl: { type: String, default: null } });
const page = usePage();
const form = useForm({ body: '' });
const send = () => form.post(route('portal.message', props.ticket.token), { preserveScroll: true, onSuccess: () => form.reset() });
const s = computed(() => props.ticket.status);
const headline = computed(() => (props.ticket.picked_up_at ? 'Appareil récupéré' : s.value.is_ready ? 'Votre appareil est prêt !' : s.value.is_closed ? 'Réparation terminée' : 'Réparation en cours'));
</script>

<template>
    <Head :title="`Suivi ${ticket.number}`" />
    <div class="min-h-screen bg-slate-100">
        <header class="bg-slate-950 text-white">
            <div class="mx-auto flex max-w-2xl items-center gap-3 px-4 py-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brand-700"><Wrench class="h-5 w-5" /></div>
                <div><div class="font-bold">{{ store.name }}</div><div class="text-xs text-slate-400">Suivi de réparation</div></div>
            </div>
        </header>

        <main class="mx-auto max-w-2xl space-y-5 px-4 py-6">
            <div v-if="page.props.flash?.success" class="flex items-center gap-2 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800 ring-1 ring-emerald-600/20"><CheckCircle2 class="h-5 w-5 text-emerald-500" />{{ page.props.flash.success }}</div>

            <section class="card overflow-hidden">
                <div class="p-6" :class="s.is_ready ? 'bg-gradient-to-br from-emerald-500 to-emerald-700 text-white' : 'bg-gradient-to-br from-brand-600 to-brand-800 text-white'">
                    <p class="text-sm opacity-80">Bonjour {{ ticket.customer_first_name }},</p>
                    <h1 class="mt-1 flex items-center gap-2 text-2xl font-bold"><component :is="s.is_ready ? PackageCheck : Clock" class="h-7 w-7" />{{ headline }}</h1>
                    <p class="mt-2 text-sm opacity-90">Statut actuel : <strong>{{ s.name }}</strong></p>
                </div>
                <dl class="grid grid-cols-2 gap-4 p-6 text-sm">
                    <div><dt class="text-slate-500">Réparation</dt><dd class="font-mono font-semibold">{{ ticket.number }}</dd></div>
                    <div><dt class="text-slate-500">Appareil</dt><dd class="flex items-center gap-1.5 font-medium"><Smartphone class="h-4 w-4 text-slate-400" />{{ ticket.device }}</dd></div>
                    <div><dt class="text-slate-500">Déposé le</dt><dd class="font-medium">{{ date(ticket.created_at) }}</dd></div>
                    <div><dt class="text-slate-500">Date prévue</dt><dd class="font-medium">{{ date(ticket.due_at) }}</dd></div>
                    <div v-if="ticket.estimated_price"><dt class="text-slate-500">Prix estimé</dt><dd class="font-semibold">{{ money(ticket.estimated_price) }}</dd></div>
                    <div v-if="ticket.deposit_amount"><dt class="text-slate-500">Acompte versé</dt><dd class="font-medium">{{ money(ticket.deposit_amount) }}</dd></div>
                </dl>
                <div v-if="ticket.warranty_until" class="mx-6 mb-6 flex items-center gap-2 rounded-xl bg-emerald-50 p-3 text-sm text-emerald-800"><ShieldCheck class="h-5 w-5 text-emerald-500" /> Réparation garantie jusqu'au {{ date(ticket.warranty_until) }}</div>
            </section>

            <section class="card p-6">
                <h2 class="card-title mb-4">Panne signalée</h2>
                <p class="text-sm whitespace-pre-line text-slate-700">{{ ticket.problem }}</p>
                <template v-if="ticket.diagnosis"><h3 class="mt-4 mb-1 text-sm font-semibold text-slate-900">Diagnostic</h3><p class="text-sm whitespace-pre-line text-slate-700">{{ ticket.diagnosis }}</p></template>
            </section>

            <section v-if="account?.points || account?.contracts?.length" class="card space-y-4 p-6">
                <h2 class="font-semibold text-slate-900">Mon compte client</h2>
                <div v-if="account.points" class="flex items-center gap-3 rounded-xl bg-violet-50 p-4">
                    <Coins class="h-6 w-6 text-violet-600" />
                    <div><div class="font-semibold text-violet-900">{{ account.points.balance.toLocaleString('fr-BE') }} point(s)</div><div class="text-sm text-violet-800">soit {{ money(account.points.balance * account.points.value) }} à utiliser en magasin</div></div>
                </div>
                <a v-for="c in account.contracts" :key="c.number" :href="c.url" class="flex items-center gap-3 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200 hover:bg-slate-100">
                    <FileSignature class="h-5 w-5 text-brand-600" />
                    <div class="min-w-0 flex-1"><div class="font-medium text-slate-900">{{ c.title }}</div><div class="text-sm text-slate-500">Contrat {{ c.number }} · jusqu'au {{ date(c.ends_on) }}<span v-if="c.remaining !== null"> · reste {{ hours(Math.max(0, c.remaining)) }}</span></div></div>
                </a>
            </section>

            <a v-if="bookingUrl" :href="bookingUrl" class="card flex items-center justify-between gap-3 p-5 transition hover:bg-slate-50">
                <span><span class="block font-semibold text-slate-900">Prendre rendez-vous</span><span class="text-sm text-slate-500">Réservez votre passage en magasin, sans attente.</span></span>
                <span class="btn-primary">Réserver</span>
            </a>

            <section v-if="documents?.quotes?.length || documents?.invoices?.length" class="card p-6">
                <h2 class="card-title mb-4">Devis et factures</h2>
                <ul class="space-y-2">
                    <li v-for="q in documents.quotes" :key="q.number">
                        <a :href="q.url" class="flex items-center justify-between gap-3 rounded-xl p-3 ring-1 ring-slate-200 transition hover:bg-slate-50">
                            <span class="flex items-center gap-2 text-sm font-medium"><FileText class="h-4 w-4 text-brand-500" /> Devis {{ q.number }}</span>
                            <span class="text-right text-sm"><span class="font-semibold">{{ money(q.total_gross) }}</span>
                                <span v-if="q.status === 'sent'" class="block text-xs font-semibold text-brand-600">À valider →</span>
                                <span v-else-if="q.status === 'accepted' || q.status === 'invoiced'" class="block text-xs text-emerald-600">Accepté</span>
                            </span>
                        </a>
                    </li>
                    <li v-for="i in documents.invoices" :key="i.label">
                        <a :href="i.url" target="_blank" class="flex items-center justify-between gap-3 rounded-xl p-3 ring-1 ring-slate-200 transition hover:bg-slate-50">
                            <span class="flex items-center gap-2 text-sm font-medium"><Receipt class="h-4 w-4 text-slate-400" /> {{ i.label }}</span>
                            <span class="text-right text-sm"><span class="font-semibold">{{ money(i.total_gross) }}</span>
                                <span v-if="Number(i.balance) > 0" class="block text-xs text-amber-600">Reste {{ money(i.balance) }}</span>
                                <span v-else class="block text-xs text-slate-400">PDF</span>
                            </span>
                        </a>
                    </li>
                </ul>
            </section>

            <section class="card p-6">
                <h2 class="card-title mb-4">Étapes</h2>
                <ol class="space-y-4">
                    <li v-for="(h, i) in history" :key="i" class="flex gap-3">
                        <span class="mt-1 h-3 w-3 shrink-0 rounded-full ring-4 ring-white" :class="colorOf(h.color).dot" />
                        <div><div class="text-sm font-medium text-slate-900">{{ h.name }}</div><div class="text-xs text-slate-500">{{ formatDateTime(h.at) }}</div></div>
                    </li>
                </ol>
            </section>

            <section class="card p-6">
                <h2 class="card-title mb-4 flex items-center gap-2"><MessageSquare class="h-5 w-5 text-slate-400" /> Messages</h2>
                <ul class="space-y-3">
                    <li v-for="(m, i) in messages" :key="i" class="flex" :class="m.from === 'customer' ? 'justify-end' : 'justify-start'">
                        <div class="max-w-[85%] rounded-2xl px-4 py-2.5 text-sm" :class="m.from === 'customer' ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-800'">
                            <p class="whitespace-pre-line">{{ m.body }}</p>
                            <p class="mt-1 text-[11px] opacity-70">{{ formatDateTime(m.at) }}</p>
                        </div>
                    </li>
                    <li v-if="!messages.length" class="text-sm text-slate-500">Aucun message. Posez votre question au magasin ci-dessous.</li>
                </ul>
                <form class="mt-4 flex gap-2" @submit.prevent="send">
                    <textarea v-model="form.body" rows="2" class="input" placeholder="Votre message au magasin…" aria-label="Message" />
                    <button type="submit" class="btn-primary self-end" :disabled="form.body.trim().length < 2 || form.processing" aria-label="Envoyer"><Send class="h-4 w-4" /></button>
                </form>
                <p v-if="form.errors.body" class="mt-1 text-sm text-red-600">{{ form.errors.body }}</p>
            </section>

            <section class="card p-6 text-sm">
                <h2 class="card-title mb-3">{{ store.name }}</h2>
                <p class="flex items-start gap-2 text-slate-700"><MapPin class="mt-0.5 h-4 w-4 text-slate-400" />{{ store.street }}, {{ store.postal_code }} {{ store.city }}</p>
                <a v-if="store.phone" :href="`tel:${store.phone}`" class="mt-2 flex items-center gap-2 text-brand-700"><Phone class="h-4 w-4" />{{ store.phone }}</a>
            </section>
        </main>
    </div>
</template>
