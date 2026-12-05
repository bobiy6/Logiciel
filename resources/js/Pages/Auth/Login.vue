<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { CheckCircle2, LogIn } from '@lucide/vue';
import GuestLayout from '../../Layouts/GuestLayout.vue';
import TextInput from '../../Components/TextInput.vue';

defineProps({ status: { type: String, default: null } });

const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post(route('login'), { onFinish: () => form.reset('password') });
</script>

<template>
    <GuestLayout>
        <Head title="Connexion" />
        <h1 class="text-2xl font-bold tracking-tight text-slate-900">Connexion</h1>
        <p class="mt-2 text-sm text-slate-500">Connectez-vous à votre espace de travail.</p>
        <p v-if="status" class="mt-6 flex gap-2 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800 ring-1 ring-emerald-600/20"><CheckCircle2 class="h-5 w-5 shrink-0 text-emerald-500" />{{ status }}</p>
        <form class="mt-8 space-y-5" @submit.prevent="submit">
            <TextInput id="email" v-model="form.email" label="Adresse e-mail" type="email" autocomplete="username" required :error="form.errors.email" />
            <div>
                <TextInput id="password" v-model="form.password" label="Mot de passe" type="password" autocomplete="current-password" required :error="form.errors.password" />
            </div>
            <div class="flex items-center justify-between">
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input v-model="form.remember" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-600" /> Rester connecté
                </label>
                <Link :href="route('password.request')" class="link text-sm">Mot de passe oublié ?</Link>
            </div>
            <button type="submit" class="btn-primary w-full py-2.5" :disabled="form.processing"><LogIn class="h-4 w-4" /> Se connecter</button>
        </form>
    </GuestLayout>
</template>
