<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, FileSignature } from '@lucide/vue';
import PageHeader from '../../Components/PageHeader.vue';
import CustomerSearch from '../../Components/CustomerSearch.vue';
import Toggle from '../../Components/Toggle.vue';

const props = defineProps({ contract: Object, customer: Object, types: Object, vatCodes: Array });
const c = props.contract;
const customer = ref(props.customer ?? null);
const today = new Date().toISOString().slice(0, 10);
const form = useForm({
    customer_id: props.customer?.id ?? null,
    type: c?.type ?? 'maintenance',
    title: c?.title ?? '',
    description: c?.description ?? '',
    internal_notes: c?.internal_notes ?? '',
    starts_on: c?.starts_on ?? today,
    duration_months: c?.duration_months ?? 12,
    ends_on: c?.ends_on ?? '',
    price: c?.price ?? '',
    vat_code: c?.vat_code ?? 'standard',
    auto_renew: c?.auto_renew ?? true,
    notice_days: c?.notice_days ?? 30,
    included_hours: c?.included_minutes != null ? c.included_minutes / 60 : '',
});
watch(customer, (v) => (form.customer_id = v?.id ?? null));
const computedEnd = computed(() => {
    if (!form.starts_on || !form.duration_months) return '';
    const d = new Date(form.starts_on);
    d.setMonth(d.getMonth() + Number(form.duration_months));
    d.setDate(d.getDate() - 1);
    return d.toLocaleDateString('fr-BE');
});
function save() {
    const data = (d) => {
        const out = { ...d };
        if (c) { delete out.customer_id; delete out.starts_on; }
        return out;
    };
    c ? form.transform(data).put(route('contracts.update', c.id)) : form.post(route('contracts.store'));
}
const presets = [
    { label: 'Maintenance annuelle PC', type: 'maintenance', title: 'Maintenance annuelle — postes informatiques', hours: 6, price: 249, description: "Nettoyage et entretien préventif des postes une fois par an.\nMises à jour système et antivirus.\nIntervention prioritaire en atelier (sous 48 h ouvrables).\nPrêt d'un appareil de remplacement selon disponibilité." },
    { label: 'Assistance à distance', type: 'support', title: 'Assistance informatique à distance', hours: 10, price: 390, description: "Assistance par téléphone et prise de main à distance, du lundi au vendredi de 9 h à 18 h.\nDécompte par tranche de 15 minutes sur le crédit d'heures inclus." },
];
function applyPreset(p) {
    Object.assign(form, { type: p.type, title: p.title, included_hours: p.hours, price: p.price, description: p.description });
}
</script>

<template>
    <Head :title="c ? `Contrat ${c.number}` : 'Nouveau contrat'" />
    <Link :href="c ? route('contracts.show', c.id) : route('contracts.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Retour</Link>
    <PageHeader :title="c ? `Modifier le contrat ${c.number}` : 'Nouveau contrat'" subtitle="Le prix indiqué est TVAC, pour toute la période. La facture se prépare depuis la fiche du contrat." :icon="FileSignature" />

    <form class="grid gap-6 lg:grid-cols-3" @submit.prevent="save">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <h2 class="card-title mb-4">Client</h2>
                <CustomerSearch v-if="!c" v-model="customer" :error="form.errors.customer_id" />
                <div v-else class="font-semibold">{{ customer?.display_name }}</div>
            </section>
            <section class="card space-y-4 p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="card-title">Objet du contrat</h2>
                    <div v-if="!c" class="flex flex-wrap gap-2"><button v-for="p in presets" :key="p.label" type="button" class="btn-secondary text-xs" @click="applyPreset(p)">{{ p.label }}</button></div>
                </div>
                <div class="grid gap-4 sm:grid-cols-3">
                    <div><label class="label" for="ct-type">Type</label><select id="ct-type" v-model="form.type" class="input"><option v-for="(l, k) in types" :key="k" :value="k">{{ l }}</option></select></div>
                    <div class="sm:col-span-2"><label class="label" for="ct-title">Intitulé</label><input id="ct-title" v-model="form.title" class="input" /><p v-if="form.errors.title" class="mt-1 text-sm text-red-600">{{ form.errors.title }}</p></div>
                </div>
                <div><label class="label" for="ct-desc">Prestations couvertes et conditions (visibles par le client)</label><textarea id="ct-desc" v-model="form.description" rows="6" class="input" /></div>
                <div><label class="label" for="ct-notes">Notes internes (jamais montrées au client)</label><textarea id="ct-notes" v-model="form.internal_notes" rows="2" class="input" /></div>
            </section>
        </div>
        <aside class="space-y-6">
            <section class="card space-y-4 p-6">
                <h2 class="card-title">Période et prix</h2>
                <div class="grid grid-cols-2 gap-4">
                    <div><label class="label" for="ct-start">Début</label><input id="ct-start" v-model="form.starts_on" type="date" class="input" :disabled="!!c" /></div>
                    <div><label class="label" for="ct-dur">Durée (mois)</label><input id="ct-dur" v-model="form.duration_months" inputmode="numeric" class="input" /></div>
                </div>
                <div><label class="label" for="ct-end">Fin</label><input id="ct-end" v-model="form.ends_on" type="date" class="input" /><p class="mt-1 text-xs text-slate-500">{{ c ? 'Modifiable pour prolonger ou raccourcir la période.' : `Laissez vide : ${computedEnd || 'calculée selon la durée'}.` }}</p><p v-if="form.errors.ends_on" class="mt-1 text-sm text-red-600">{{ form.errors.ends_on }}</p></div>
                <div class="grid grid-cols-2 gap-4">
                    <div><label class="label" for="ct-price">Prix TVAC (€)</label><input id="ct-price" v-model="form.price" inputmode="decimal" class="input" placeholder="0" /><p v-if="form.errors.price" class="mt-1 text-sm text-red-600">{{ form.errors.price }}</p></div>
                    <div><label class="label" for="ct-vat">TVA</label><select id="ct-vat" v-model="form.vat_code" class="input"><option v-for="v in vatCodes" :key="v.code ?? v.value" :value="v.code ?? v.value">{{ v.label }}</option></select></div>
                </div>
                <div><label class="label" for="ct-hours">Heures incluses</label><input id="ct-hours" v-model="form.included_hours" inputmode="decimal" class="input" placeholder="Illimité / non suivi" /><p class="mt-1 text-xs text-slate-500">Le temps des tickets rattachés est décompté à la clôture.</p></div>
            </section>
            <section class="card space-y-4 p-6">
                <h2 class="card-title">Reconduction</h2>
                <Toggle v-model="form.auto_renew" label="Reconduction automatique" description="Nouvelle période créée à l'échéance, avec sa facture en brouillon." />
                <div><label class="label" for="ct-notice">Alerte avant échéance (jours)</label><input id="ct-notice" v-model="form.notice_days" inputmode="numeric" class="input" /><p class="mt-1 text-xs text-slate-500">E-mail « Contrat bientôt expiré » envoyé au client.</p></div>
            </section>
            <button type="submit" class="btn-primary w-full justify-center" :disabled="form.processing">{{ c ? 'Enregistrer' : 'Créer le contrat' }}</button>
        </aside>
    </form>
</template>
