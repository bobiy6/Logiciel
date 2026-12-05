<script setup>
import { Head } from '@inertiajs/vue3';
import { CalendarClock, Clock, Download, FileSignature, Mail, Phone, RefreshCw, Wrench } from '@lucide/vue';
import { date, money } from '../../Composables/format';
import { hours } from '../../Composables/contracts';

const props = defineProps({ token: String, contract: Object, usages: Array, customer_name: String, store: Object });
const c = props.contract;
const pct = () => Math.min(100, (c.used_minutes / Math.max(1, c.included_minutes)) * 100);
</script>

<template>
    <Head :title="`Contrat ${c.number}`" />
    <div class="min-h-screen bg-slate-100">
        <header class="bg-slate-950 text-white">
            <div class="mx-auto flex max-w-3xl items-center gap-3 px-4 py-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brand-700"><Wrench class="h-5 w-5" /></div>
                <div class="flex-1"><div class="font-bold">{{ store.name }}</div><div class="text-xs text-slate-400">Votre contrat</div></div>
                <a :href="route('portal.contract.pdf', token)" target="_blank" class="btn bg-white/10 text-white hover:bg-white/20"><Download class="h-4 w-4" /> PDF</a>
            </div>
        </header>
        <main class="mx-auto max-w-3xl space-y-5 px-4 py-6">
            <section class="card overflow-hidden">
                <div class="bg-gradient-to-br from-brand-600 to-brand-800 p-6 text-white">
                    <p class="flex items-center gap-2 text-sm opacity-80"><FileSignature class="h-4 w-4" /> {{ c.type_label }} · {{ c.number }}</p>
                    <h1 class="mt-1 text-2xl font-bold">{{ c.title }}</h1>
                    <p class="mt-1 text-sm opacity-90">{{ customer_name }}</p>
                </div>
                <div class="grid gap-4 p-6 sm:grid-cols-3">
                    <div><div class="flex items-center gap-1 text-xs font-semibold text-slate-500 uppercase"><CalendarClock class="h-3.5 w-3.5" /> Période</div><div class="mt-1 font-semibold">{{ date(c.starts_on) }} → {{ date(c.ends_on) }}</div><div class="text-sm text-slate-500">{{ c.status === 'active' ? (c.days_left >= 0 ? `encore ${c.days_left} jour(s)` : 'échu') : c.status_label }}</div></div>
                    <div><div class="flex items-center gap-1 text-xs font-semibold text-slate-500 uppercase"><RefreshCw class="h-3.5 w-3.5" /> Reconduction</div><div class="mt-1 font-semibold">{{ c.auto_renew ? 'Automatique' : 'Sur demande' }}</div><div class="text-sm text-slate-500">{{ c.price ? money(c.price) + ' TVAC / période' : '' }}</div></div>
                    <div v-if="c.included_minutes !== null"><div class="flex items-center gap-1 text-xs font-semibold text-slate-500 uppercase"><Clock class="h-3.5 w-3.5" /> Temps restant</div><div class="mt-1 font-semibold" :class="c.remaining_minutes < 0 ? 'text-red-600' : ''">{{ hours(Math.max(0, c.remaining_minutes)) }}</div><div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full bg-brand-500" :style="{ width: pct() + '%' }" /></div></div>
                </div>
                <div v-if="c.expiring" class="mx-6 mb-6 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">Votre contrat arrive bientôt à échéance. {{ c.auto_renew ? 'Il sera reconduit automatiquement.' : 'Contactez-nous pour le renouveler.' }}</div>
            </section>
            <section v-if="c.description" class="card p-6"><h2 class="mb-2 font-semibold text-slate-900">Ce qui est couvert</h2><p class="text-sm whitespace-pre-line text-slate-700">{{ c.description }}</p></section>
            <section class="card overflow-hidden">
                <h2 class="border-b border-slate-100 px-6 py-4 font-semibold text-slate-900">Interventions</h2>
                <ul class="divide-y divide-slate-100 text-sm">
                    <li v-for="u in usages" :key="u.id" class="flex justify-between gap-3 px-6 py-3"><div><div class="font-medium">{{ u.description }}</div><div class="text-xs text-slate-500">{{ date(u.used_on) }}</div></div><div class="font-medium tabular-nums">{{ hours(u.minutes) }}</div></li>
                    <li v-if="!usages.length" class="px-6 py-6 text-center text-slate-500">Aucune intervention pour le moment.</li>
                </ul>
            </section>
            <section class="card flex flex-wrap items-center justify-between gap-3 p-6 text-sm">
                <div><div class="font-semibold">{{ store.name }}</div><div class="text-slate-500">Une question sur votre contrat ?</div></div>
                <div class="flex gap-2"><a v-if="store.phone" :href="`tel:${store.phone}`" class="btn-secondary"><Phone class="h-4 w-4" /> {{ store.phone }}</a><a v-if="store.email" :href="`mailto:${store.email}`" class="btn-secondary"><Mail class="h-4 w-4" /> E-mail</a></div>
            </section>
        </main>
    </div>
</template>
