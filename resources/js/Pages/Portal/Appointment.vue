<script setup>
import { Head, router, usePage } from '@inertiajs/vue3';
import { CalendarCheck, CalendarX, CheckCircle2, MapPin, Phone, Wrench } from '@lucide/vue';

const props = defineProps({ token: String, appointment: Object, store: Object, timezone: String, bookingUrl: String });
const page = usePage();
const a = props.appointment;
const when = new Date(a.starts_at).toLocaleString('fr-BE', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit', timeZone: props.timezone });
const cancel = () => confirm('Annuler ce rendez-vous ?') && router.post(route('booking.cancel', props.token), {}, { preserveScroll: true });
</script>

<template>
    <Head title="Votre rendez-vous" />
    <div class="min-h-screen bg-slate-100">
        <header class="bg-slate-950 text-white"><div class="mx-auto flex max-w-xl items-center gap-3 px-4 py-5"><div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brand-700"><Wrench class="h-5 w-5" /></div><div class="font-bold">{{ store.name }}</div></div></header>
        <main class="mx-auto max-w-xl space-y-5 px-4 py-6">
            <div v-if="page.props.flash?.success" class="flex items-center gap-2 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800 ring-1 ring-emerald-600/20"><CheckCircle2 class="h-5 w-5 text-emerald-500" />{{ page.props.flash.success }}</div>
            <section class="card p-6 text-center">
                <component :is="a.status === 'cancelled' ? CalendarX : CalendarCheck" class="mx-auto h-12 w-12" :class="a.status === 'cancelled' ? 'text-slate-400' : 'text-brand-600'" />
                <h1 class="mt-3 text-xl font-bold first-letter:uppercase">{{ when }}</h1>
                <p class="mt-1 text-slate-600">{{ a.reason }}<span v-if="a.device"> · {{ a.device }}</span></p>
                <p class="mt-2 text-sm font-medium" :class="a.status === 'cancelled' ? 'text-slate-500' : 'text-emerald-700'">{{ a.status_label }}</p>
                <button v-if="a.cancellable" type="button" class="btn-secondary mt-5" @click="cancel">Annuler le rendez-vous</button>
                <a v-if="a.status === 'cancelled'" :href="bookingUrl" class="btn-primary mt-5">Reprendre un rendez-vous</a>
            </section>
            <section class="card space-y-2 p-6 text-sm text-slate-600">
                <div class="flex items-center gap-2"><MapPin class="h-4 w-4" /> {{ store.street }}, {{ store.postal_code }} {{ store.city }}</div>
                <a v-if="store.phone" :href="`tel:${store.phone}`" class="flex items-center gap-2 hover:text-brand-700"><Phone class="h-4 w-4" /> {{ store.phone }}</a>
            </section>
        </main>
    </div>
</template>
