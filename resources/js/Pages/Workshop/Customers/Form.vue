<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Building2, ContactRound, ShieldCheck, User } from '@lucide/vue';
import { api } from '../../../Composables/api';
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
    vat_number: c.vat_number ?? '', legal_form: c.legal_form ?? '', company_number: c.company_number ?? '', billing_email: c.billing_email ?? '', email: c.email ?? '', phone: c.phone ?? '', mobile: c.mobile ?? '', street: c.street ?? '',
    postal_code: c.postal_code ?? '', city: c.city ?? '', country_code: c.country_code ?? 'BE', notes: c.notes ?? '',
    accepts_email: c.accepts_email ?? true, accepts_sms: c.accepts_sms ?? false, accepts_marketing: c.accepts_marketing ?? false,
});
const vies = ref({ loading: false, result: null, error: null });
async function checkVat() {
    vies.value = { loading: true, result: null, error: null };
    try {
        const r = await api(route('customers.vat-check'), { method: 'POST', body: { vat_number: form.vat_number, customer_id: c.id ?? null } });
        vies.value = { loading: false, result: r, error: null };
        if (r.valid && r.name && !form.company_name) form.company_name = r.name;
    } catch (e) {
        vies.value = { loading: false, result: null, error: e.message };
    }
}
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
                <TextInput id="legal_form" v-model="form.legal_form" label="Forme juridique" placeholder="SRL, SA, SAS, SARL…" :error="form.errors.legal_form" />
                <div>
                    <label for="vat_number" class="label">Numéro de TVA</label>
                    <div class="flex gap-2">
                        <input id="vat_number" v-model="form.vat_number" class="input" placeholder="BE0123456789" />
                        <button type="button" class="btn-secondary shrink-0" :disabled="!form.vat_number || vies.loading" @click="checkVat"><ShieldCheck class="h-4 w-4" /> {{ vies.loading ? 'Vérification…' : 'Vérifier (VIES)' }}</button>
                    </div>
                    <p v-if="form.errors.vat_number" class="mt-1 text-sm text-red-600">{{ form.errors.vat_number }}</p>
                    <p v-if="vies.result?.valid" class="mt-1.5 text-sm text-emerald-700">Numéro valide{{ vies.result.name ? ` : ${vies.result.name}` : '' }}{{ vies.result.address ? ` — ${vies.result.address}` : '' }}</p>
                    <p v-else-if="vies.result" class="mt-1.5 text-sm text-red-600">Numéro de TVA inconnu dans VIES.</p>
                    <p v-if="vies.error" class="mt-1.5 text-sm text-amber-700">{{ vies.error }}</p>
                </div>
                <TextInput id="company_number" v-model="form.company_number" label="Numéro d'entreprise (BCE / SIREN)" :error="form.errors.company_number" />
                <TextInput id="billing_email" v-model="form.billing_email" type="email" label="E-mail de facturation" help="Si différent de l'e-mail principal." :error="form.errors.billing_email" />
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
