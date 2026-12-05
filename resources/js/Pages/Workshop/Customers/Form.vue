<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Building2, ContactRound, User } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import FormField from '../../../Components/FormField.vue';
import FormSection from '../../../Components/FormSection.vue';
import Toggle from '../../../Components/Toggle.vue';

const props = defineProps({ customer: { type: Object, default: null } });
const editing = computed(() => !!props.customer);
const c = props.customer ?? {};
const form = useForm({
    type: c.type ?? 'individual', first_name: c.first_name ?? '', last_name: c.last_name ?? '', company_name: c.company_name ?? '',
    vat_number: c.vat_number ?? '', email: c.email ?? '', phone: c.phone ?? '', mobile: c.mobile ?? '', street: c.street ?? '',
    postal_code: c.postal_code ?? '', city: c.city ?? '', country_code: c.country_code ?? 'BE', notes: c.notes ?? '',
    accepts_email: c.accepts_email ?? true, accepts_sms: c.accepts_sms ?? false, accepts_marketing: c.accepts_marketing ?? false,
});
const submit = () => (editing.value ? form.put(route('customers.update', c.id)) : form.post(route('customers.store')));
</script>

<template>
    <Head :title="editing ? 'Modifier le client' : 'Nouveau client'" />
    <PageHeader :title="editing ? customer.display_name : 'Nouveau client'" :icon="ContactRound" />
    <form @submit.prevent="submit">
        <FormSection title="Identité" description="Particulier ou entreprise. Pour une entreprise, indiquez aussi la personne de contact.">
            <div class="grid grid-cols-2 gap-3">
                <label v-for="(t, k) in { individual: ['Particulier', User], company: ['Entreprise', Building2] }" :key="k"
                    class="flex cursor-pointer items-center gap-3 rounded-xl p-4 ring-1 ring-slate-200 transition has-[:checked]:bg-brand-50/60 has-[:checked]:ring-2 has-[:checked]:ring-brand-500">
                    <input v-model="form.type" type="radio" :value="k" class="sr-only" />
                    <component :is="t[1]" class="h-5 w-5 text-slate-500" /><span class="text-sm font-semibold text-slate-900">{{ t[0] }}</span>
                </label>
            </div>
            <div v-if="form.type === 'company'" class="grid gap-5 sm:grid-cols-2">
                <TextInput id="company_name" v-model="form.company_name" label="Société" required :error="form.errors.company_name" />
                <TextInput id="vat_number" v-model="form.vat_number" label="Numéro de TVA" :error="form.errors.vat_number" />
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <TextInput id="first_name" v-model="form.first_name" label="Prénom" :error="form.errors.first_name" />
                <TextInput id="last_name" v-model="form.last_name" label="Nom" :required="form.type === 'individual'" :error="form.errors.last_name" />
            </div>
        </FormSection>
        <FormSection title="Coordonnées" description="Au moins un e-mail ou un téléphone, pour prévenir le client.">
            <TextInput id="email" v-model="form.email" label="E-mail" type="email" :error="form.errors.email" />
            <div class="grid gap-5 sm:grid-cols-2">
                <TextInput id="phone" v-model="form.phone" label="Téléphone" type="tel" :error="form.errors.phone" />
                <TextInput id="mobile" v-model="form.mobile" label="GSM / mobile" type="tel" :error="form.errors.mobile" />
            </div>
            <TextInput id="street" v-model="form.street" label="Adresse" :error="form.errors.street" />
            <div class="grid gap-5 sm:grid-cols-4">
                <TextInput id="postal_code" v-model="form.postal_code" label="Code postal" :error="form.errors.postal_code" />
                <div class="sm:col-span-2"><TextInput id="city" v-model="form.city" label="Ville" :error="form.errors.city" /></div>
                <FormField id="country_code" label="Pays">
                    <select id="country_code" v-model="form.country_code" class="input">
                        <option value="BE">Belgique</option><option value="FR">France</option><option value="LU">Luxembourg</option><option value="NL">Pays-Bas</option><option value="DE">Allemagne</option>
                    </select>
                </FormField>
            </div>
        </FormSection>
        <FormSection title="Consentements" description="Ce que le client accepte de recevoir (RGPD).">
            <Toggle v-model="form.accepts_email" label="E-mails de suivi de réparation" description="Changements de statut, appareil prêt, relances." />
            <Toggle v-model="form.accepts_sms" label="SMS / WhatsApp" description="Notifications par message (quand l'option sera activée)." />
            <Toggle v-model="form.accepts_marketing" label="Offres et demandes d'avis" description="Promotions, demande d'avis après la réparation." />
        </FormSection>
        <FormSection title="Notes internes" description="Jamais visibles par le client.">
            <FormField id="notes" label="Notes" :error="form.errors.notes">
                <textarea id="notes" v-model="form.notes" rows="4" class="input" />
            </FormField>
        </FormSection>
        <div class="flex justify-end gap-2">
            <Link :href="editing ? route('customers.show', c.id) : route('customers.index')" class="btn-secondary">Annuler</Link>
            <button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
