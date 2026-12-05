<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import { CalendarCheck, Clock, MapPin, Phone, Wrench } from '@lucide/vue';
import { api } from '../../Composables/api';

const props = defineProps({ bookingKey: String, store: Object, reasons: Array, intro: String, days: Array, timezone: String, smsEnabled: Boolean });
const day = ref(null);
const slots = ref([]);
const loading = ref(false);
const form = useForm({ reason: props.reasons[0], starts_at: '', name: '', email: '', phone: '', device: '', message: '', accepts_sms: false, website: '' });
const fmtDay = (d) => new Date(d + 'T12:00:00').toLocaleDateString('fr-BE', { weekday: 'short', day: 'numeric', month: 'short' });
async function pickDay(d) {
    day.value = d;
    form.starts_at = '';
    loading.value = true;
    try { slots.value = (await api(route('booking.slots', { key: props.bookingKey, date: d }))).filter((s) => s.available); } finally { loading.value = false; }
}
const timeOf = (iso) => new Date(iso).toLocaleTimeString('fr-BE', { hour: '2-digit', minute: '2-digit', timeZone: props.timezone });
const submit = () => form.post(route('booking.store', props.bookingKey), { preserveScroll: true });
</script>

<template>
    <Head :title="`Rendez-vous — ${store.name}`" />
    <div class="min-h-screen bg-slate-100">
        <header class="bg-slate-950 text-white">
            <div class="mx-auto flex max-w-3xl items-center gap-3 px-4 py-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brand-700"><Wrench class="h-5 w-5" /></div>
                <div><div class="font-bold">{{ store.name }}</div><div class="text-xs text-slate-400">Prendre rendez-vous</div></div>
            </div>
        </header>
        <main class="mx-auto max-w-3xl space-y-5 px-4 py-6">
            <section class="card p-6">
                <h1 class="text-xl font-bold text-slate-900">Réservez votre passage en magasin</h1>
                <p class="mt-1 text-sm text-slate-600">{{ intro }}</p>
                <div class="mt-3 flex flex-wrap gap-4 text-sm text-slate-500"><span class="inline-flex items-center gap-1"><MapPin class="h-4 w-4" /> {{ store.street }}, {{ store.postal_code }} {{ store.city }}</span><a v-if="store.phone" :href="`tel:${store.phone}`" class="inline-flex items-center gap-1 hover:text-brand-700"><Phone class="h-4 w-4" /> {{ store.phone }}</a></div>
            </section>

            <section class="card p-6">
                <h2 class="mb-3 font-semibold">1. Motif de votre visite</h2>
                <div class="flex flex-wrap gap-2"><button v-for="r in reasons" :key="r" type="button" class="rounded-full px-3 py-1.5 text-sm ring-1" :class="form.reason === r ? 'bg-brand-600 text-white ring-brand-600' : 'ring-slate-200 hover:bg-slate-50'" @click="form.reason = r">{{ r }}</button></div>
            </section>

            <section class="card p-6">
                <h2 class="mb-3 font-semibold">2. Jour et heure</h2>
                <div v-if="days.length" class="flex gap-2 overflow-x-auto pb-2">
                    <button v-for="d in days" :key="d.date" type="button" class="min-w-20 shrink-0 rounded-xl px-3 py-2 text-center text-sm ring-1" :class="day === d.date ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white ring-slate-200 hover:bg-slate-50'" @click="pickDay(d.date)">
                        <div class="font-semibold first-letter:uppercase">{{ fmtDay(d.date) }}</div><div class="text-xs opacity-75">{{ d.free }} créneau(x)</div>
                    </button>
                </div>
                <p v-else class="text-sm text-slate-500">Aucun créneau disponible pour le moment. Appelez-nous !</p>
                <div v-if="day" class="mt-4 grid grid-cols-3 gap-2 sm:grid-cols-6">
                    <button v-for="s in slots" :key="s.start" type="button" class="rounded-lg py-2 text-sm font-medium ring-1" :class="form.starts_at === s.start ? 'bg-brand-600 text-white ring-brand-600' : 'ring-slate-200 hover:bg-brand-50'" @click="form.starts_at = s.start">{{ timeOf(s.start) }}</button>
                    <p v-if="!loading && !slots.length" class="col-span-full text-sm text-slate-500">Plus de créneau libre ce jour-là.</p>
                </div>
                <p v-if="form.errors.starts_at" class="mt-2 text-sm text-red-600">{{ form.errors.starts_at }}</p>
            </section>

            <section v-if="form.starts_at" class="card space-y-4 p-6">
                <h2 class="font-semibold">3. Vos coordonnées</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label" for="b-n">Nom et prénom</label><input id="b-n" v-model="form.name" class="input" autocomplete="name" /><p v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</p></div>
                    <div><label class="label" for="b-p">Téléphone</label><input id="b-p" v-model="form.phone" class="input" autocomplete="tel" /><p v-if="form.errors.phone" class="mt-1 text-sm text-red-600">{{ form.errors.phone }}</p></div>
                    <div><label class="label" for="b-e">E-mail</label><input id="b-e" v-model="form.email" type="email" class="input" autocomplete="email" /><p v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</p></div>
                    <div><label class="label" for="b-d">Appareil (facultatif)</label><input id="b-d" v-model="form.device" class="input" placeholder="iPhone 13, PC portable HP…" /></div>
                </div>
                <div><label class="label" for="b-m">Message (facultatif)</label><textarea id="b-m" v-model="form.message" rows="2" class="input" placeholder="Décrivez le problème en quelques mots" /></div>
                <input v-model="form.website" type="text" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true" />
                <label v-if="smsEnabled" class="flex items-start gap-2 text-sm text-slate-600"><input v-model="form.accepts_sms" type="checkbox" class="mt-1 rounded border-slate-300" /> J'accepte de recevoir un rappel par SMS.</label>
                <button type="button" class="btn-primary w-full justify-center py-3 text-base" :disabled="form.processing" @click="submit"><CalendarCheck class="h-5 w-5" /> Confirmer le rendez-vous de {{ timeOf(form.starts_at) }}</button>
                <p class="flex items-center gap-1 text-xs text-slate-500"><Clock class="h-3.5 w-3.5" /> Vous recevez une confirmation par e-mail, avec un lien pour annuler si besoin.</p>
            </section>
        </main>
    </div>
</template>
