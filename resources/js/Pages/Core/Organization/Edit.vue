<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import FormField from '../../../Components/FormField.vue';
import { useAuth } from '../../../Composables/useAuth';

const props = defineProps({ organization: { type: Object, required: true } });
const { can } = useAuth();
const form = useForm({ name: props.organization.name, email: props.organization.email, phone: props.organization.phone, timezone: props.organization.timezone });
</script>

<template>
    <Head title="Organisation" />
    <PageHeader title="Organisation" subtitle="Société qui utilise le logiciel. Les informations légales sont définies par magasin." />
    <form class="card max-w-2xl space-y-4 p-6" @submit.prevent="form.put(route('organization.update'))">
        <fieldset :disabled="!can('organization.update')" class="space-y-4">
            <TextInput id="name" v-model="form.name" label="Nom" required :error="form.errors.name" />
            <div class="grid gap-4 sm:grid-cols-2">
                <TextInput id="email" v-model="form.email" label="E-mail" type="email" :error="form.errors.email" />
                <TextInput id="phone" v-model="form.phone" label="Téléphone" :error="form.errors.phone" />
            </div>
            <FormField id="timezone" label="Fuseau horaire" :error="form.errors.timezone">
                <select id="timezone" v-model="form.timezone" class="input">
                    <option value="Europe/Brussels">Europe/Brussels</option>
                    <option value="Europe/Paris">Europe/Paris</option>
                    <option value="Europe/Luxembourg">Europe/Luxembourg</option>
                </select>
            </FormField>
        </fieldset>
        <div v-if="can('organization.update')" class="flex justify-end">
            <button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
