<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import TextInput from '../../Components/TextInput.vue';

const props = defineProps({ token: { type: String, required: true }, email: { type: String, default: '' } });
const form = useForm({ token: props.token, email: props.email ?? '', password: '', password_confirmation: '' });
const submit = () => form.post(route('password.store'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <GuestLayout>
        <Head title="Choisir un mot de passe" />
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Choisir un mot de passe</h1>
        <p class="mt-2 text-sm text-slate-500">Au moins 10 caractères, avec des lettres et des chiffres.</p>
        <form class="mt-8 space-y-5" @submit.prevent="submit">
            <TextInput id="email" v-model="form.email" label="Adresse e-mail" type="email" autocomplete="username" required :error="form.errors.email" />
            <TextInput id="password" v-model="form.password" label="Nouveau mot de passe" type="password" autocomplete="new-password" required :error="form.errors.password" />
            <TextInput id="password_confirmation" v-model="form.password_confirmation" label="Confirmation" type="password" autocomplete="new-password" required />
            <button type="submit" class="btn-primary w-full py-2.5" :disabled="form.processing"><KeyRound class="h-4 w-4" /> Enregistrer</button>
        </form>
    </GuestLayout>
</template>
