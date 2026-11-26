<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import TextInput from '../../Components/TextInput.vue';

const props = defineProps({ token: { type: String, required: true }, email: { type: String, default: '' } });
const form = useForm({ token: props.token, email: props.email ?? '', password: '', password_confirmation: '' });
const submit = () => form.post(route('password.store'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <GuestLayout>
        <Head title="Choisir un mot de passe" />
        <h2 class="mb-6 text-lg font-semibold">Choisir un mot de passe</h2>
        <form class="space-y-4" @submit.prevent="submit">
            <TextInput id="email" v-model="form.email" label="Adresse e-mail" type="email" autocomplete="username" required :error="form.errors.email" />
            <TextInput id="password" v-model="form.password" label="Nouveau mot de passe" type="password" autocomplete="new-password" required help="Au moins 10 caractères, avec des lettres et des chiffres." :error="form.errors.password" />
            <TextInput id="password_confirmation" v-model="form.password_confirmation" label="Confirmation" type="password" autocomplete="new-password" required />
            <button type="submit" class="btn-primary w-full" :disabled="form.processing">Enregistrer</button>
        </form>
    </GuestLayout>
</template>
