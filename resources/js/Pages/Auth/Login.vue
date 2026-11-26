<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import TextInput from '../../Components/TextInput.vue';

defineProps({ status: { type: String, default: null } });

const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post(route('login'), { onFinish: () => form.reset('password') });
</script>

<template>
    <GuestLayout>
        <Head title="Connexion" />
        <h2 class="mb-6 text-lg font-semibold">Connexion</h2>
        <p v-if="status" class="mb-4 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ status }}</p>
        <form class="space-y-4" @submit.prevent="submit">
            <TextInput id="email" v-model="form.email" label="Adresse e-mail" type="email" autocomplete="username" required :error="form.errors.email" />
            <TextInput id="password" v-model="form.password" label="Mot de passe" type="password" autocomplete="current-password" required :error="form.errors.password" />
            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input v-model="form.remember" type="checkbox" class="rounded border-slate-300 text-brand-600" /> Rester connecté
            </label>
            <button type="submit" class="btn-primary w-full" :disabled="form.processing">Se connecter</button>
            <div class="text-center">
                <Link :href="route('password.request')" class="text-sm text-brand-600 hover:underline">Mot de passe oublié ?</Link>
            </div>
        </form>
    </GuestLayout>
</template>
