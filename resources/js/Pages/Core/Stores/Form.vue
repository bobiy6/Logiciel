<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import FormField from '../../../Components/FormField.vue';
import Checkbox from '../../../Components/Checkbox.vue';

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
    <PageHeader :title="editing ? `Magasin ${store.name}` : 'Nouveau magasin'" />

    <form class="max-w-3xl space-y-6" @submit.prevent="submit">
        <section class="card space-y-4 p-6">
            <h2 class="font-semibold">Identification</h2>
            <FormField id="country_code" label="Pays" required :error="form.errors.country_code" :help="editing ? 'Le pays ne peut plus être modifié après la création.' : 'Active automatiquement les règles légales et comptables du pays.'">
                <select id="country_code" v-model="form.country_code" class="input" :disabled="editing">
                    <option v-for="c in countries" :key="c.code" :value="c.code">{{ c.name }}</option>
                </select>
            </FormField>
            <div class="grid gap-4 sm:grid-cols-3">
                <TextInput id="code" v-model="form.code" label="Code" required help="Ex. BXL — utilisé dans la numérotation." :error="form.errors.code" />
                <div class="sm:col-span-2"><TextInput id="name" v-model="form.name" label="Nom du magasin" required :error="form.errors.name" /></div>
            </div>
        </section>

        <section class="card space-y-4 p-6">
            <h2 class="font-semibold">Informations légales</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="sm:col-span-2"><TextInput id="legal_name" v-model="form.legal_name" label="Raison sociale" required :error="form.errors.legal_name" /></div>
                <TextInput id="legal_form" v-model="form.legal_form" label="Forme juridique" :error="form.errors.legal_form" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <TextInput id="company_number" v-model="form.company_number" :label="country?.company_number_label ?? 'Numéro d\'entreprise'" required :error="form.errors.company_number" />
                <TextInput id="vat_number" v-model="form.vat_number" label="Numéro de TVA" help="Déduit du numéro d'entreprise si laissé vide." :error="form.errors.vat_number" />
            </div>
            <Checkbox v-model="form.vat_subject" label="Assujetti à la TVA" />
            <div class="grid gap-4 sm:grid-cols-2">
                <TextInput
                    v-for="field in country?.legal_fields ?? []"
                    :id="`legal_${field.key}`"
                    :key="field.key"
                    v-model="form.legal[field.key]"
                    :label="field.label"
                    :required="field.required"
                    :error="form.errors[`legal.${field.key}`]"
                />
            </div>
        </section>

        <section class="card space-y-4 p-6">
            <h2 class="font-semibold">Adresse et contact</h2>
            <TextInput id="street" v-model="form.street" label="Rue et numéro" required :error="form.errors.street" />
            <div class="grid gap-4 sm:grid-cols-3">
                <TextInput id="postal_code" v-model="form.postal_code" label="Code postal" required :error="form.errors.postal_code" />
                <div class="sm:col-span-2"><TextInput id="city" v-model="form.city" label="Ville" required :error="form.errors.city" /></div>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <TextInput id="email" v-model="form.email" label="E-mail" type="email" :error="form.errors.email" />
                <TextInput id="phone" v-model="form.phone" label="Téléphone" :error="form.errors.phone" />
                <TextInput id="website" v-model="form.website" label="Site web" :error="form.errors.website" />
            </div>
            <Checkbox v-if="editing" v-model="form.is_active" label="Magasin actif" />
        </section>

        <div class="flex justify-end gap-2">
            <Link :href="route('stores.index')" class="btn-secondary">Annuler</Link>
            <button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
