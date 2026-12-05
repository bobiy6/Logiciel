<script setup>
import { ref } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { CheckCircle2, Download, FileText, Phone, ThumbsDown, Wrench } from '@lucide/vue';
import DocumentPreview from '../../Components/DocumentPreview.vue';
import SignaturePad from '../../Components/SignaturePad.vue';
import { date, money } from '../../Composables/format';

const props = defineProps({ token: String, document: Object, can_answer: Boolean, customer_name: String, store: Object });
const page = usePage();
const accept = useForm({ name: props.customer_name, signature: null, terms: false });
const refuse = useForm({ reason: '' });
const mode = ref(null);
const submitAccept = () => accept.post(route('portal.quote.accept', props.token), { preserveScroll: true, onSuccess: () => (mode.value = null) });
const submitRefuse = () => refuse.post(route('portal.quote.refuse', props.token), { preserveScroll: true, onSuccess: () => (mode.value = null) });
const d = props.document;
</script>

<template>
    <Head :title="`Devis ${d.number}`" />
    <div class="min-h-screen bg-slate-100">
        <header class="bg-slate-950 text-white">
            <div class="mx-auto flex max-w-4xl items-center gap-3 px-4 py-5">
                <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brand-700"><Wrench class="h-5 w-5" /></div>
                <div class="flex-1"><div class="font-bold">{{ store.name }}</div><div class="text-xs text-slate-400">Votre devis</div></div>
                <a :href="route('portal.quote.pdf', token)" target="_blank" class="btn bg-white/10 text-white hover:bg-white/20"><Download class="h-4 w-4" /> PDF</a>
            </div>
        </header>

        <main class="mx-auto max-w-4xl space-y-5 px-4 py-6">
            <div v-if="page.props.flash?.success" class="flex items-center gap-2 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800 ring-1 ring-emerald-600/20"><CheckCircle2 class="h-5 w-5 text-emerald-500" />{{ page.props.flash.success }}</div>

            <section class="card overflow-hidden">
                <div class="bg-gradient-to-br from-brand-600 to-brand-800 p-6 text-white">
                    <p class="text-sm opacity-80">Devis {{ d.number }}{{ d.device ? ` · ${d.device}` : '' }}</p>
                    <h1 class="mt-1 text-3xl font-bold">{{ money(d.total_gross) }} <span class="text-base font-medium opacity-80">TVAC</span></h1>
                    <p v-if="d.valid_until" class="mt-2 text-sm opacity-90">Valable jusqu'au {{ date(d.valid_until) }}</p>
                </div>

                <div v-if="d.status === 'accepted' || d.status === 'invoiced'" class="flex items-center gap-3 p-6 text-emerald-800">
                    <CheckCircle2 class="h-6 w-6 text-emerald-500" />
                    <div><div class="font-semibold">Devis accepté</div><div class="text-sm">Le {{ date(d.accepted_at) }} par {{ d.accepted_by_name }}. Merci !</div></div>
                </div>
                <div v-else-if="d.status === 'refused'" class="p-6 text-slate-600">Vous avez refusé ce devis. Le magasin vous recontactera pour la suite.</div>
                <div v-else-if="!can_answer" class="p-6 text-slate-600">Ce devis n'est plus valable. Contactez le magasin pour un nouveau devis.</div>

                <div v-else class="p-6">
                    <template v-if="mode !== 'refuse'">
                        <h2 class="text-lg font-semibold text-slate-900">Donner votre accord</h2>
                        <p class="mt-1 text-sm text-slate-500">Lisez le devis ci-dessous, puis signez pour lancer la réparation.</p>
                        <div class="mt-4 grid gap-4">
                            <div><label class="label" for="name">Votre nom</label><input id="name" v-model="accept.name" class="input" /><p v-if="accept.errors.name" class="mt-1 text-sm text-red-600">{{ accept.errors.name }}</p></div>
                            <div>
                                <SignaturePad v-model="accept.signature" label="Votre signature" />
                                <p v-if="accept.errors.signature" class="mt-1 text-sm text-red-600">{{ accept.errors.signature }}</p>
                            </div>
                            <label class="flex items-start gap-2 text-sm text-slate-700">
                                <input v-model="accept.terms" type="checkbox" class="mt-0.5 rounded border-slate-300 text-brand-600" />
                                <span>J'accepte ce devis de {{ money(d.total_gross) }} TVAC et les conditions indiquées.</span>
                            </label>
                            <p v-if="accept.errors.terms" class="text-sm text-red-600">{{ accept.errors.terms }}</p>
                            <p v-if="accept.errors.quote" class="text-sm text-red-600">{{ accept.errors.quote }}</p>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <button type="button" class="btn flex-1 bg-emerald-600 py-3 text-base text-white hover:bg-emerald-700" :disabled="accept.processing" @click="submitAccept"><CheckCircle2 class="h-5 w-5" /> J'accepte le devis</button>
                                <button type="button" class="btn-secondary" @click="mode = 'refuse'"><ThumbsDown class="h-4 w-4" /> Refuser</button>
                            </div>
                        </div>
                    </template>
                    <template v-else>
                        <h2 class="text-lg font-semibold text-slate-900">Refuser le devis</h2>
                        <label class="label mt-4" for="reason">Pouvez-vous nous dire pourquoi ? (facultatif)</label>
                        <textarea id="reason" v-model="refuse.reason" rows="3" class="input" />
                        <div class="mt-4 flex gap-2">
                            <button type="button" class="btn-secondary" @click="mode = null">Retour</button>
                            <button type="button" class="btn-danger" :disabled="refuse.processing" @click="submitRefuse">Confirmer le refus</button>
                        </div>
                    </template>
                </div>
            </section>

            <DocumentPreview :doc="document" />

            <section class="card flex flex-wrap items-center justify-between gap-3 p-6 text-sm">
                <div class="flex items-center gap-2 font-semibold"><FileText class="h-4 w-4 text-slate-400" /> Une question sur ce devis ?</div>
                <div class="flex gap-4">
                    <a v-if="store.phone" :href="`tel:${store.phone}`" class="link inline-flex items-center gap-1"><Phone class="h-4 w-4" />{{ store.phone }}</a>
                    <a v-if="store.email" :href="`mailto:${store.email}`" class="link">{{ store.email }}</a>
                </div>
            </section>
        </main>
    </div>
</template>
