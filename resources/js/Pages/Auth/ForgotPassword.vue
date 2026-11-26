<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import TextInput from '../../Components/TextInput.vue';

defineProps({ status: { type: String, default: null } });
const form = useForm({ email: '' });
</script>

<template>
    <GuestLayout>
        <Head title="Mot de passe oublié" />
        <h2 class="mb-2 text-lg font-semibold">Mot de passe oublié</h2>
        <p class="mb-6 text-sm text-slate-600">Indiquez votre adresse e-mail : nous vous enverrons un lien pour choisir un nouveau mot de passe.</p>
        <p v-if="status" class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ status }}</p>
        <form class="space-y-4" @submit.prevent="form.post(route('password.email'))">
            <TextInput id="email" v-model="form.email" label="Adresse e-mail" type="email" autocomplete="username" required :error="form.errors.email" />
            <button type="submit" class="btn-primary w-full" :disabled="form.processing">Envoyer le lien</button>
            <div class="text-center"><Link :href="route('login')" class="text-sm text-brand-600 hover:underline">Retour à la connexion</Link></div>
        </form>
    </GuestLayout>
</template>
