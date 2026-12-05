<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { Building2 } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import FormField from '../../../Components/FormField.vue';
import FormSection from '../../../Components/FormSection.vue';
import { useAuth } from '../../../Composables/useAuth';

const props = defineProps({ organization: { type: Object, required: true } });
const { can } = useAuth();
const form = useForm({ name: props.organization.name, email: props.organization.email, phone: props.organization.phone, timezone: props.organization.timezone });
</script>

<template>
    <Head title="Organisation" />
    <PageHeader title="Organisation" subtitle="Société qui utilise le logiciel. Les informations légales sont définies par magasin." :icon="Building2" />
    <form @submit.prevent="form.put(route('organization.update'))">
        <FormSection title="Informations générales" description="Nom affiché dans le logiciel et coordonnées de contact principales.">
            <fieldset :disabled="!can('organization.update')" class="space-y-5">
                <TextInput id="name" v-model="form.name" label="Nom" required :error="form.errors.name" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <TextInput id="email" v-model="form.email" label="E-mail" type="email" :error="form.errors.email" />
                    <TextInput id="phone" v-model="form.phone" label="Téléphone" :error="form.errors.phone" />
                </div>
            </fieldset>
        </FormSection>
        <FormSection title="Région" description="Les dates et heures sont affichées dans ce fuseau horaire.">
            <fieldset :disabled="!can('organization.update')">
                <FormField id="timezone" label="Fuseau horaire" :error="form.errors.timezone">
                    <select id="timezone" v-model="form.timezone" class="input">
                        <option value="Europe/Brussels">Bruxelles (Europe/Brussels)</option>
                        <option value="Europe/Paris">Paris (Europe/Paris)</option>
                        <option value="Europe/Luxembourg">Luxembourg (Europe/Luxembourg)</option>
                    </select>
                </FormField>
            </fieldset>
        </FormSection>
        <div v-if="can('organization.update')" class="flex justify-end">
            <button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
