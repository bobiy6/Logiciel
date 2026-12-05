<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { Receipt } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import FormSection from '../../../Components/FormSection.vue';

const props = defineProps({ settings: Object, accounts: Object, canUpdate: Boolean });
const s = props.settings;
const form = useForm({
    quote_validity_days: s.quote_validity_days, quote_reminder_days: s.quote_reminder_days,
    payment_terms_days: s.payment_terms_days, payment_terms_days_business: s.payment_terms_days_business,
    invoice_reminder_days: [...s.invoice_reminder_days], quote_footer: s.quote_footer ?? '', invoice_footer: s.invoice_footer ?? '',
    accounts: Object.fromEntries(Object.entries(props.accounts).map(([code, a]) => [code, { ...a.values }])),
    reminders_text: s.invoice_reminder_days.join(', '),
});
const accountLabels = {
    customers: 'Clients', sales_services: 'Ventes — prestations', sales_goods: 'Ventes — marchandises', vat_collected: 'TVA collectée',
    bank: 'Banque', cash: 'Caisse (espèces)', card: 'Paiements par carte', other: 'Autres paiements', journal_sales: 'Code journal des ventes', journal_bank: 'Code journal de trésorerie',
};
function submit() {
    form.transform((d) => ({ ...d, invoice_reminder_days: d.reminders_text.split(/[,; ]+/).map(Number).filter((n) => n > 0) }))
        .put(route('sales.settings.update'), { preserveScroll: true });
}
</script>

<template>
    <Head title="Réglages des ventes" />
    <PageHeader title="Réglages des ventes" subtitle="Délais, relances automatiques, textes des documents et comptes comptables." :icon="Receipt" />

    <form class="space-y-6" @submit.prevent="submit">
        <FormSection title="Devis" description="Validité proposée et relance automatique des devis sans réponse.">
            <div class="grid gap-5 sm:grid-cols-2">
                <div><label class="label" for="qv">Validité (jours)</label><input id="qv" v-model="form.quote_validity_days" type="number" min="1" class="input" :disabled="!canUpdate" /></div>
                <div><label class="label" for="qr">Relance après (jours, 0 = jamais)</label><input id="qr" v-model="form.quote_reminder_days" type="number" min="0" class="input" :disabled="!canUpdate" /></div>
            </div>
            <div><label class="label" for="qf">Texte en bas des devis</label><textarea id="qf" v-model="form.quote_footer" rows="2" class="input" :disabled="!canUpdate" /></div>
        </FormSection>

        <FormSection title="Factures" description="Délais de paiement et rappels envoyés automatiquement chaque matin.">
            <div class="grid gap-5 sm:grid-cols-2">
                <div><label class="label" for="pt">Délai de paiement — particuliers (jours)</label><input id="pt" v-model="form.payment_terms_days" type="number" min="0" class="input" :disabled="!canUpdate" /><p class="mt-1 text-xs text-slate-500">0 = payable à la réception.</p></div>
                <div><label class="label" for="ptb">Délai de paiement — professionnels (jours)</label><input id="ptb" v-model="form.payment_terms_days_business" type="number" min="0" class="input" :disabled="!canUpdate" /></div>
            </div>
            <div><label class="label" for="rem">Rappels de paiement (jours après l'échéance)</label><input id="rem" v-model="form.reminders_text" class="input" placeholder="7, 21, 45" :disabled="!canUpdate" /></div>
            <div><label class="label" for="if">Texte en bas des factures</label><textarea id="if" v-model="form.invoice_footer" rows="2" class="input" :disabled="!canUpdate" /></div>
        </FormSection>

        <FormSection v-for="(a, code) in accounts" :key="code" :title="`Comptes comptables — ${a.name}`" description="Utilisés par l'export FEC. Laissez les valeurs proposées si votre comptable ne demande rien d'autre.">
            <div class="grid gap-4 sm:grid-cols-2">
                <div v-for="(label, key) in accountLabels" :key="key">
                    <label class="label" :for="`acc-${code}-${key}`">{{ label }}</label>
                    <input :id="`acc-${code}-${key}`" v-model="form.accounts[code][key]" class="input font-mono" :placeholder="a.defaults[key]" :disabled="!canUpdate" />
                </div>
            </div>
        </FormSection>

        <div v-if="canUpdate" class="flex justify-end"><button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button></div>
    </form>
</template>
