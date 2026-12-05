<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, CheckCircle2, Send } from '@lucide/vue';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import TextInput from '../../Components/TextInput.vue';

defineProps({ status: { type: String, default: null } });
const form = useForm({ email: '' });
</script>

<template>
    <GuestLayout>
        <Head title="Mot de passe oublié" />
        <Link :href="route('login')" class="mb-8 inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 hover:text-slate-900"><ArrowLeft class="h-4 w-4" /> Retour à la connexion</Link>
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Mot de passe oublié</h1>
        <p class="mt-2 text-sm text-slate-500">Indiquez votre adresse e-mail : nous vous enverrons un lien pour choisir un nouveau mot de passe.</p>
        <p v-if="status" class="mt-6 flex gap-2 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 ring-1 ring-emerald-600/20"><CheckCircle2 class="h-5 w-5 shrink-0 text-emerald-500" />{{ status }}</p>
        <form class="mt-8 space-y-5" @submit.prevent="form.post(route('password.email'))">
            <TextInput id="email" v-model="form.email" label="Adresse e-mail" type="email" autocomplete="username" required :error="form.errors.email" />
            <button type="submit" class="btn-primary w-full py-2.5" :disabled="form.processing"><Send class="h-4 w-4" /> Envoyer le lien</button>
        </form>
    </GuestLayout>
</template>
