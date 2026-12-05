<script setup>
import Toggle from './Toggle.vue';

defineProps({ form: Object });
const err = (form, k) => form.errors[k];
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2"><label class="label" for="s-name">Nom</label><input id="s-name" v-model="form.name" class="input" /><p v-if="err(form, 'name')" class="mt-1 text-sm text-red-600">{{ err(form, 'name') }}</p></div>
        <div><label class="label" for="s-contact">Contact</label><input id="s-contact" v-model="form.contact_name" class="input" /></div>
        <div><label class="label" for="s-account">Notre n° client</label><input id="s-account" v-model="form.customer_account" class="input" /></div>
        <div><label class="label" for="s-email">E-mail</label><input id="s-email" v-model="form.email" type="email" class="input" /><p v-if="err(form, 'email')" class="mt-1 text-sm text-red-600">{{ err(form, 'email') }}</p></div>
        <div><label class="label" for="s-phone">Téléphone</label><input id="s-phone" v-model="form.phone" class="input" /></div>
        <div><label class="label" for="s-web">Site web</label><input id="s-web" v-model="form.website" class="input" placeholder="https://" /><p v-if="err(form, 'website')" class="mt-1 text-sm text-red-600">{{ err(form, 'website') }}</p></div>
        <div><label class="label" for="s-vat">N° de TVA</label><input id="s-vat" v-model="form.vat_number" class="input" /></div>
        <div class="sm:col-span-2"><label class="label" for="s-street">Adresse</label><input id="s-street" v-model="form.street" class="input" /></div>
        <div class="grid grid-cols-[1fr_2fr_auto] gap-2 sm:col-span-2">
            <div><label class="label" for="s-pc">Code postal</label><input id="s-pc" v-model="form.postal_code" class="input" /></div>
            <div><label class="label" for="s-city">Ville</label><input id="s-city" v-model="form.city" class="input" /></div>
            <div><label class="label" for="s-country">Pays</label><input id="s-country" v-model="form.country_code" maxlength="2" class="input w-20 uppercase" /></div>
        </div>
        <div><label class="label" for="s-lead">Délai de livraison (jours)</label><input id="s-lead" v-model="form.lead_time_days" inputmode="numeric" class="input" /></div>
        <div><label class="label" for="s-terms">Délai de paiement (jours)</label><input id="s-terms" v-model="form.payment_terms_days" inputmode="numeric" class="input" /></div>
        <div class="sm:col-span-2"><label class="label" for="s-notes">Notes</label><textarea id="s-notes" v-model="form.notes" rows="2" class="input" /></div>
        <div class="sm:col-span-2"><Toggle v-model="form.is_active" label="Fournisseur actif" /></div>
    </div>
</template>
