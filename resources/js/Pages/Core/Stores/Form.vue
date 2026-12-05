<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import FormField from '../../../Components/FormField.vue';
import Toggle from '../../../Components/Toggle.vue';
import FormSection from '../../../Components/FormSection.vue';
import { Store } from '@lucide/vue';

const props = defineProps({ store: { type: Object, default: null }, countries: { type: Array, required: true } });
const editing = computed(() => !!props.store);

const form = useForm({
    code: props.store?.code ?? '',
    name: props.store?.name ?? '',
    country_code: props.store?.country_code ?? props.countries[0]?.code,
    legal_name: props.store?.legal_name ?? '',
    legal_form: props.store?.legal_form ?? '',
    company_number: props.store?.company_number ?? '',
    vat_number: props.store?.vat_number ?? '',
    vat_subject: props.store?.vat_subject ?? true,
    email: props.store?.email ?? '',
    phone: props.store?.phone ?? '',
    website: props.store?.website ?? '',
    street: props.store?.street ?? '',
    postal_code: props.store?.postal_code ?? '',
    city: props.store?.city ?? '',
    legal: { ...(props.store?.legal ?? {}) },
    is_active: props.store?.is_active ?? true,
});

const country = computed(() => props.countries.find((c) => c.code === form.country_code));

const submit = () => (editing.value ? form.put(route('stores.update', props.store.id)) : form.post(route('stores.store')));
</script>

<template>
    <Head :title="editing ? 'Modifier le magasin' : 'Nouveau magasin'" />
    <PageHeader :title="editing ? store.name : 'Nouveau magasin'" :subtitle="editing ? `Code ${store.code}` : 'Un lieu physique : atelier, boutique ou point de dépôt.'" :icon="Store" />

    <form @submit.prevent="submit">
        <FormSection title="Identification" description="Le pays active automatiquement les règles légales et comptables. Il ne peut plus être modifié ensuite.">
            <FormField id="country_code" label="Pays" required :error="form.errors.country_code" :help="editing ? 'Le pays ne peut plus être modifié après la création.' : null">
                <div class="grid grid-cols-2 gap-3">
                    <label
                        v-for="c in countries"
                        :key="c.code"
                        class="flex cursor-pointer items-center gap-3 rounded-xl p-4 ring-1 ring-slate-200 transition has-[:checked]:bg-brand-50/60 has-[:checked]:ring-2 has-[:checked]:ring-brand-500"
                        :class="{ 'cursor-not-allowed opacity-60': editing }"
                    >
                        <input v-model="form.country_code" type="radio" name="country_code" :value="c.code" :disabled="editing" class="sr-only" />
                        <span class="text-2xl">{{ c.code === 'BE' ? '🇧🇪' : c.code === 'FR' ? '🇫🇷' : '🏳️' }}</span>
                        <span class="text-sm font-semibold text-slate-900">{{ c.name }}</span>
                    </label>
                </div>
            </FormField>
            <div class="grid gap-5 sm:grid-cols-3">
                <TextInput id="code" v-model="form.code" label="Code" required help="Ex. BXL — utilisé dans la numérotation." :error="form.errors.code" />
                <div class="sm:col-span-2"><TextInput id="name" v-model="form.name" label="Nom du magasin" required :error="form.errors.name" /></div>
            </div>
        </FormSection>

        <FormSection title="Informations légales" description="Elles apparaîtront sur les devis, factures et tickets de caisse de ce magasin.">
            <div class="grid gap-5 sm:grid-cols-3">
                <div class="sm:col-span-2"><TextInput id="legal_name" v-model="form.legal_name" label="Raison sociale" required :error="form.errors.legal_name" /></div>
                <TextInput id="legal_form" v-model="form.legal_form" label="Forme juridique" :error="form.errors.legal_form" />
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <TextInput id="company_number" v-model="form.company_number" :label="country?.company_number_label ?? 'Numéro d\'entreprise'" required :error="form.errors.company_number" />
                <TextInput id="vat_number" v-model="form.vat_number" label="Numéro de TVA" help="Déduit du numéro d'entreprise si laissé vide." :error="form.errors.vat_number" />
            </div>
            <div v-if="country?.legal_fields?.length" class="grid gap-5 sm:grid-cols-2">
                <TextInput
                    v-for="field in country.legal_fields"
                    :id="`legal_${field.key}`"
                    :key="field.key"
                    v-model="form.legal[field.key]"
                    :label="field.label"
                    :required="field.required"
                    :error="form.errors[`legal.${field.key}`]"
                />
            </div>
            <div class="border-t border-slate-100 pt-5">
                <Toggle v-model="form.vat_subject" label="Assujetti à la TVA" description="Désactivez pour une franchise de TVA (petite entreprise)." />
            </div>
        </FormSection>

        <FormSection title="Adresse et contact" description="Coordonnées affichées aux clients.">
            <TextInput id="street" v-model="form.street" label="Rue et numéro" required :error="form.errors.street" />
            <div class="grid gap-5 sm:grid-cols-3">
                <TextInput id="postal_code" v-model="form.postal_code" label="Code postal" required :error="form.errors.postal_code" />
                <div class="sm:col-span-2"><TextInput id="city" v-model="form.city" label="Ville" required :error="form.errors.city" /></div>
            </div>
            <div class="grid gap-5 sm:grid-cols-3">
                <TextInput id="email" v-model="form.email" label="E-mail" type="email" :error="form.errors.email" />
                <TextInput id="phone" v-model="form.phone" label="Téléphone" :error="form.errors.phone" />
                <TextInput id="website" v-model="form.website" label="Site web" :error="form.errors.website" />
            </div>
            <div v-if="editing" class="border-t border-slate-100 pt-5">
                <Toggle v-model="form.is_active" label="Magasin actif" description="Un magasin inactif n'est plus proposé dans le sélecteur." />
            </div>
        </FormSection>

        <div class="sticky bottom-0 -mx-4 mt-2 flex justify-end gap-2 border-t border-slate-200 bg-slate-100/90 px-4 py-4 backdrop-blur sm:mx-0 sm:border-0 sm:bg-transparent sm:px-0 sm:backdrop-blur-none">
            <Link :href="route('stores.index')" class="btn-secondary">Annuler</Link>
            <button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
