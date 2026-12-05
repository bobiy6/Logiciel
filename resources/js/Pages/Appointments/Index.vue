<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { CalendarDays, ChevronLeft, ChevronRight, Copy, ExternalLink, Plus, Settings2, Wrench } from '@lucide/vue';
import PageHeader from '../../Components/PageHeader.vue';
import Modal from '../../Components/Modal.vue';
import Badge from '../../Components/Badge.vue';
import Toggle from '../../Components/Toggle.vue';
import CustomerSearch from '../../Components/CustomerSearch.vue';
import { api } from '../../Composables/api';
import { useAuth } from '../../Composables/useAuth';

const props = defineProps({ week: String, days: Array, appointments: Array, upcoming: Number, today: Number, statuses: Object, settings: Object, bookingUrl: String, dayNames: Object, timezone: String, canSettings: Boolean });
const { can } = useAuth();
const statusColor = { confirmed: 'sky', done: 'emerald', no_show: 'amber', cancelled: 'slate' };
const todayStr = new Date().toISOString().slice(0, 10);
const shift = (n) => { const d = new Date(props.week); d.setDate(d.getDate() + n * 7); router.get(route('appointments.index'), { week: d.toISOString().slice(0, 10) }, { preserveScroll: true }); };
const dayLabel = (d) => new Date(d + 'T12:00:00').toLocaleDateString('fr-BE', { weekday: 'long', day: 'numeric', month: 'long' });
const byDay = computed(() => Object.fromEntries(props.days.map((d) => [d, props.appointments.filter((a) => a.date === d)])));
const copied = ref(false);
const copy = async () => { await navigator.clipboard.writeText(props.bookingUrl); copied.value = true; setTimeout(() => (copied.value = false), 1500); };

// Détail
const selected = ref(null);
const notes = ref('');
const select = (a) => { selected.value = a; notes.value = a.internal_notes ?? ''; };
const setStatus = (status) => router.put(route('appointments.update', selected.value.id), { status }, { preserveScroll: true, onSuccess: () => (selected.value = null) });
const saveNotes = () => router.put(route('appointments.update', selected.value.id), { internal_notes: notes.value }, { preserveScroll: true });
const convert = () => router.post(route('appointments.convert', selected.value.id));

// Nouveau rendez-vous
const creating = ref(false);
const customer = ref(null);
const form = useForm({ customer_id: null, name: '', email: '', phone: '', date: todayStr, time: '', reason: props.settings.reasons[0], device: '', internal_notes: '' });
const slots = ref([]);
watch(() => form.date, async (d) => { if (d) slots.value = await api(route('appointments.slots', { date: d })); }, { immediate: true });
watch(customer, (c) => (form.customer_id = c?.id ?? null));
const save = () => form.post(route('appointments.store'), { preserveScroll: true, onSuccess: () => { creating.value = false; form.reset(); customer.value = null; } });

// Réglages
const editing = ref(false);
const sform = useForm({
    enabled: props.settings.enabled, slot_minutes: props.settings.slot_minutes, capacity: props.settings.capacity, min_notice_hours: props.settings.min_notice_hours,
    max_days_ahead: props.settings.max_days_ahead, intro: props.settings.intro, reasons: [...props.settings.reasons],
    hours: Object.fromEntries(Object.keys(props.dayNames).map((d) => [d, (props.settings.hours[d] ?? []).map((r) => [...r])])),
});
const saveSettings = () => sform.put(route('appointments.settings'), { preserveScroll: true, onSuccess: () => (editing.value = false) });
</script>

<template>
    <Head title="Rendez-vous" />
    <PageHeader title="Rendez-vous" :subtitle="`${today} aujourd'hui · ${upcoming} à venir. Vos clients réservent en ligne depuis votre lien ou le portail.`" :icon="CalendarDays">
        <button type="button" class="btn-secondary" @click="copy"><Copy class="h-4 w-4" /> {{ copied ? 'Lien copié !' : 'Lien de réservation' }}</button>
        <a :href="bookingUrl" target="_blank" class="btn-secondary"><ExternalLink class="h-4 w-4" /> Voir la page</a>
        <button v-if="canSettings" type="button" class="btn-secondary" @click="editing = true"><Settings2 class="h-4 w-4" /> Réglages</button>
        <button v-if="can('appointments.create')" type="button" class="btn-primary" @click="creating = true"><Plus class="h-4 w-4" /> Rendez-vous</button>
    </PageHeader>

    <div class="mb-4 flex items-center gap-2">
        <button type="button" class="btn-icon" aria-label="Semaine précédente" @click="shift(-1)"><ChevronLeft class="h-5 w-5" /></button>
        <span class="font-semibold">Semaine du {{ dayLabel(week) }}</span>
        <button type="button" class="btn-icon" aria-label="Semaine suivante" @click="shift(1)"><ChevronRight class="h-5 w-5" /></button>
        <button type="button" class="link ml-2 text-sm" @click="router.get(route('appointments.index'))">Aujourd'hui</button>
    </div>

    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-7">
        <section v-for="d in days" :key="d" class="card min-h-40 p-3" :class="d === todayStr ? 'ring-2 ring-brand-400' : ''">
            <h2 class="mb-2 text-sm font-semibold first-letter:uppercase" :class="d === todayStr ? 'text-brand-700' : 'text-slate-700'">{{ dayLabel(d) }}</h2>
            <button v-for="a in byDay[d]" :key="a.id" type="button" class="mb-2 block w-full rounded-lg p-2 text-left text-xs ring-1 transition hover:shadow" :class="a.status === 'cancelled' ? 'bg-slate-50 text-slate-400 line-through ring-slate-200' : 'bg-white ring-slate-200'" @click="select(a)">
                <div class="flex items-center justify-between"><span class="font-semibold tabular-nums">{{ a.time }}</span><Badge :color="statusColor[a.status]">{{ statuses[a.status] }}</Badge></div>
                <div class="mt-1 font-medium text-slate-900">{{ a.name }}</div>
                <div class="truncate text-slate-500">{{ a.reason }}<span v-if="a.device"> · {{ a.device }}</span></div>
            </button>
            <p v-if="!byDay[d].length" class="text-xs text-slate-400">—</p>
        </section>
    </div>

    <Modal :show="!!selected" :title="selected ? `${selected.time} — ${selected.name}` : ''" @close="selected = null">
        <div v-if="selected" class="space-y-3 text-sm">
            <div class="grid gap-2 sm:grid-cols-2">
                <div><span class="text-slate-500">Motif :</span> {{ selected.reason }}</div>
                <div v-if="selected.device"><span class="text-slate-500">Appareil :</span> {{ selected.device }}</div>
                <div v-if="selected.phone"><span class="text-slate-500">Téléphone :</span> <a :href="`tel:${selected.phone}`" class="link">{{ selected.phone }}</a></div>
                <div v-if="selected.email"><span class="text-slate-500">E-mail :</span> {{ selected.email }}</div>
                <div v-if="selected.customer"><span class="text-slate-500">Fiche :</span> <Link :href="route('customers.show', selected.customer.id)" class="link">{{ selected.customer.name }}</Link></div>
                <div><span class="text-slate-500">Origine :</span> {{ selected.source === 'online' ? 'En ligne' : 'Équipe' }}</div>
            </div>
            <p v-if="selected.message" class="rounded-lg bg-slate-50 p-3">{{ selected.message }}</p>
            <div><label class="label" for="ap-n">Notes internes</label><textarea id="ap-n" v-model="notes" rows="2" class="input" @blur="saveNotes" /></div>
            <div v-if="can('appointments.update')" class="flex flex-wrap gap-2 pt-2">
                <button v-if="selected.status === 'confirmed' && can('tickets.create')" type="button" class="btn-primary" @click="convert"><Wrench class="h-4 w-4" /> Accueillir : créer le ticket</button>
                <button v-for="(label, k) in statuses" v-show="k !== selected.status" :key="k" type="button" class="btn-secondary" @click="setStatus(k)">{{ label }}</button>
            </div>
        </div>
    </Modal>

    <Modal :show="creating" title="Nouveau rendez-vous" max-width="max-w-2xl" @close="creating = false">
        <div class="space-y-4">
            <CustomerSearch v-model="customer" placeholder="Client existant (facultatif)…" />
            <div v-if="!customer" class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="n-n">Nom</label><input id="n-n" v-model="form.name" class="input" /><p v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</p></div>
                <div><label class="label" for="n-p">Téléphone</label><input id="n-p" v-model="form.phone" class="input" /></div>
                <div><label class="label" for="n-e">E-mail</label><input id="n-e" v-model="form.email" type="email" class="input" /></div>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="n-d">Date</label><input id="n-d" v-model="form.date" type="date" class="input" /></div>
                <div><label class="label" for="n-t">Heure</label><input id="n-t" v-model="form.time" type="time" class="input" /><p v-if="form.errors.time" class="mt-1 text-sm text-red-600">{{ form.errors.time }}</p></div>
                <div><label class="label" for="n-r">Motif</label><select id="n-r" v-model="form.reason" class="input"><option v-for="r in settings.reasons" :key="r">{{ r }}</option></select></div>
            </div>
            <div v-if="slots.length" class="flex flex-wrap gap-1"><button v-for="s in slots" :key="s.start" type="button" class="rounded-md px-2 py-1 text-xs ring-1" :class="form.time === s.time ? 'bg-brand-600 text-white ring-brand-600' : s.available ? 'ring-slate-200 hover:bg-slate-50' : 'text-slate-300 ring-slate-100'" @click="form.time = s.time">{{ s.time }}</button></div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="n-dev">Appareil</label><input id="n-dev" v-model="form.device" class="input" /></div>
                <div><label class="label" for="n-in">Note interne</label><input id="n-in" v-model="form.internal_notes" class="input" /></div>
            </div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="creating = false">Annuler</button><button type="button" class="btn-primary" :disabled="form.processing || !form.time" @click="save">Enregistrer</button></div>
    </Modal>

    <Modal :show="editing" title="Réglages des rendez-vous" max-width="max-w-3xl" @close="editing = false">
        <div class="space-y-5">
            <Toggle v-model="sform.enabled" label="Réservation en ligne ouverte" description="Désactivez pour fermer temporairement la page publique." />
            <div class="grid gap-4 sm:grid-cols-4">
                <div><label class="label" for="st-d">Durée d'un créneau</label><select id="st-d" v-model="sform.slot_minutes" class="input"><option v-for="m in [10, 15, 20, 30, 45, 60, 90, 120]" :key="m" :value="m">{{ m }} min</option></select></div>
                <div><label class="label" for="st-c">Clients par créneau</label><input id="st-c" v-model="sform.capacity" inputmode="numeric" class="input" /></div>
                <div><label class="label" for="st-n">Délai minimum (h)</label><input id="st-n" v-model="sform.min_notice_hours" inputmode="numeric" class="input" /></div>
                <div><label class="label" for="st-m">Réservable sur (jours)</label><input id="st-m" v-model="sform.max_days_ahead" inputmode="numeric" class="input" /></div>
            </div>
            <div>
                <h3 class="mb-2 text-sm font-semibold">Plages d'ouverture</h3>
                <div v-for="(name, d) in dayNames" :key="d" class="flex flex-wrap items-center gap-2 border-b border-slate-100 py-2 text-sm">
                    <span class="w-24 font-medium">{{ name }}</span>
                    <span v-for="(r, i) in sform.hours[d]" :key="i" class="flex items-center gap-1"><input v-model="r[0]" type="time" class="input w-28" :aria-label="`${name} ouverture`" />–<input v-model="r[1]" type="time" class="input w-28" :aria-label="`${name} fermeture`" /><button type="button" class="btn-icon" aria-label="Retirer la plage" @click="sform.hours[d].splice(i, 1)">×</button></span>
                    <button type="button" class="link text-xs" @click="sform.hours[d].push(['09:00', '12:00'])">+ plage</button>
                    <span v-if="!sform.hours[d].length" class="text-xs text-slate-400">Fermé</span>
                </div>
            </div>
            <div><label class="label" for="st-r">Motifs proposés (un par ligne)</label><textarea id="st-r" :value="sform.reasons.join('\n')" rows="4" class="input" @input="sform.reasons = $event.target.value.split('\n').map((s) => s.trim()).filter(Boolean)" /></div>
            <div><label class="label" for="st-i">Texte d'accueil</label><input id="st-i" v-model="sform.intro" class="input" /></div>
            <p v-if="Object.keys(sform.errors).length" class="text-sm text-red-600">{{ Object.values(sform.errors)[0] }}</p>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="editing = false">Annuler</button><button type="button" class="btn-primary" :disabled="sform.processing" @click="saveSettings">Enregistrer</button></div>
    </Modal>
</template>
