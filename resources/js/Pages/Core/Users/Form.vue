<script setup>
import { computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import Checkbox from '../../../Components/Checkbox.vue';

const props = defineProps({ user: { type: Object, default: null }, roles: { type: Array, required: true }, stores: { type: Array, required: true } });
const editing = computed(() => !!props.user);

const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    password: '',
    password_confirmation: '',
    is_active: props.user?.is_active ?? true,
    roles: props.user?.roles ?? [],
    stores: props.user?.stores ?? props.stores.map((s) => s.id),
});

const submit = () => (editing.value ? form.put(route('users.update', props.user.id)) : form.post(route('users.store')));
const sendInvite = () => router.post(route('users.invite', props.user.id), {}, { preserveScroll: true });
</script>

<template>
    <Head :title="editing ? 'Modifier l\'utilisateur' : 'Nouvel utilisateur'" />
    <PageHeader :title="editing ? user.name : 'Nouvel utilisateur'">
        <button v-if="editing" type="button" class="btn-secondary" @click="sendInvite">Envoyer un lien d'accès</button>
    </PageHeader>

    <form class="max-w-3xl space-y-6" @submit.prevent="submit">
        <section class="card space-y-4 p-6">
            <div class="grid gap-4 sm:grid-cols-2">
                <TextInput id="name" v-model="form.name" label="Nom complet" required :error="form.errors.name" />
                <TextInput id="email" v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <TextInput id="password" v-model="form.password" label="Mot de passe" type="password" autocomplete="new-password"
                    :help="editing ? 'Laisser vide pour ne pas changer.' : 'Laisser vide pour envoyer une invitation par e-mail.'" :error="form.errors.password" />
                <TextInput id="password_confirmation" v-model="form.password_confirmation" label="Confirmation" type="password" autocomplete="new-password" />
            </div>
            <Checkbox v-model="form.is_active" label="Compte actif" />
            <p v-if="form.errors.is_active" class="text-sm text-red-600">{{ form.errors.is_active }}</p>
        </section>

        <section class="card space-y-3 p-6">
            <h2 class="font-semibold">Grades</h2>
            <p class="text-sm text-slate-500">Les droits d'un utilisateur sont la somme des droits de ses grades.</p>
            <div class="grid gap-2 sm:grid-cols-2">
                <Checkbox v-for="r in roles" :key="r.id" v-model="form.roles" :value="r.id" :label="r.label" :description="r.description" />
            </div>
            <p v-if="form.errors.roles" class="text-sm text-red-600">{{ form.errors.roles }}</p>
        </section>

        <section class="card space-y-3 p-6">
            <h2 class="font-semibold">Magasins accessibles</h2>
            <p class="text-sm text-slate-500">Un manager accède toujours à tous les magasins.</p>
            <div class="grid gap-2 sm:grid-cols-2">
                <Checkbox v-for="s in stores" :key="s.id" v-model="form.stores" :value="s.id" :label="s.name" :description="s.code" />
            </div>
            <p v-if="form.errors.stores" class="text-sm text-red-600">{{ form.errors.stores }}</p>
        </section>

        <div class="flex justify-end gap-2">
            <Link :href="route('users.index')" class="btn-secondary">Annuler</Link>
            <button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
