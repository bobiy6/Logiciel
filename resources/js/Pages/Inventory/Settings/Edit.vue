<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { Boxes } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import FormSection from '../../../Components/FormSection.vue';
import Toggle from '../../../Components/Toggle.vue';

const props = defineProps({ settings: Object, statuses: Array, labelFormats: Object, canUpdate: Boolean });
const s = props.settings;
const form = useForm({
    parts_received_status_id: s.parts_received_status_id ?? null,
    label_format: s.label_format,
    label_show_price: !!s.label_show_price,
    buyback_terms: s.buyback_terms ?? '',
});
const submit = () => form.put(route('inventory.settings.update'), { preserveScroll: true });
</script>

<template>
    <Head title="Réglages du stock" />
    <PageHeader title="Réglages du stock" subtitle="Réception des pièces, étiquettes code-barres et rachats d'occasion." :icon="Boxes" />

    <form @submit.prevent="submit">
        <FormSection title="Pièces reçues" description="Quand toutes les pièces d'un ticket sont arrivées, le ticket peut changer de statut automatiquement (et prévenir le client si ce statut envoie un e-mail).">
            <div>
                <label class="label" for="prs">Statut du ticket à la réception des pièces</label>
                <select id="prs" v-model="form.parts_received_status_id" class="input" :disabled="!canUpdate">
                    <option :value="null">Ne pas changer le statut</option>
                    <option v-for="st in statuses" :key="st.id" :value="st.id">{{ st.name }}</option>
                </select>
            </div>
        </FormSection>

        <FormSection title="Étiquettes" description="Format de votre imprimante d'étiquettes. Code 128, lisible par toutes les douchettes.">
            <div class="space-y-2">
                <label v-for="(label, k) in labelFormats" :key="k" class="flex cursor-pointer items-center gap-3 rounded-lg px-3 py-2.5 text-sm ring-1 ring-slate-200 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-500">
                    <input v-model="form.label_format" type="radio" :value="k" class="text-brand-600" :disabled="!canUpdate" /> {{ label }}
                </label>
            </div>
            <Toggle v-model="form.label_show_price" label="Afficher le prix TVAC" description="Pratique pour les accessoires et les appareils d'occasion en vitrine." :disabled="!canUpdate" />
        </FormSection>

        <FormSection title="Rachats d'occasion" description="Texte imprimé sur la fiche de rachat et présenté au vendeur avant sa signature.">
            <div>
                <label class="label" for="bt">Conditions de rachat</label>
                <textarea id="bt" v-model="form.buyback_terms" rows="5" class="input" :disabled="!canUpdate" />
                <p v-if="form.errors.buyback_terms" class="mt-1 text-sm text-red-600">{{ form.errors.buyback_terms }}</p>
            </div>
        </FormSection>

        <div v-if="canUpdate" class="flex justify-end"><button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button></div>
    </form>
</template>
