<script setup>
import { computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Send, UserRound } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import Checkbox from '../../../Components/Checkbox.vue';
import Toggle from '../../../Components/Toggle.vue';
import FormSection from '../../../Components/FormSection.vue';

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
    <PageHeader :title="editing ? user.name : 'Nouvel utilisateur'" :subtitle="editing ? user.email : 'Créez un accès pour un membre du personnel.'" :icon="UserRound">
        <button v-if="editing" type="button" class="btn-secondary" @click="sendInvite"><Send class="h-4 w-4" /> Envoyer un lien d'accès</button>
    </PageHeader>

    <form @submit.prevent="submit">
        <FormSection title="Profil" description="Identité et identifiant de connexion.">
            <div class="grid gap-5 sm:grid-cols-2">
                <TextInput id="name" v-model="form.name" label="Nom complet" required :error="form.errors.name" />
                <TextInput id="email" v-model="form.email" label="E-mail" type="email" required :error="form.errors.email" />
            </div>
            <div class="grid gap-5 sm:grid-cols-2">
                <TextInput id="password" v-model="form.password" label="Mot de passe" type="password" autocomplete="new-password"
                    :help="editing ? 'Laisser vide pour ne pas changer.' : 'Laisser vide pour envoyer une invitation par e-mail.'" :error="form.errors.password" />
                <TextInput id="password_confirmation" v-model="form.password_confirmation" label="Confirmation" type="password" autocomplete="new-password" />
            </div>
            <div class="border-t border-slate-100 pt-5">
                <Toggle v-model="form.is_active" label="Compte actif" description="Un compte désactivé ne peut plus se connecter." />
                <p v-if="form.errors.is_active" class="mt-2 text-sm text-red-600">{{ form.errors.is_active }}</p>
            </div>
        </FormSection>

        <FormSection title="Grades" description="Les droits d'un utilisateur sont la somme des droits de ses grades.">
            <div class="grid gap-3 sm:grid-cols-2">
                <Checkbox v-for="r in roles" :key="r.id" v-model="form.roles" :value="r.id" :label="r.label" :description="r.description" boxed />
            </div>
            <p v-if="form.errors.roles" class="text-sm text-red-600">{{ form.errors.roles }}</p>
        </FormSection>

        <FormSection title="Magasins accessibles" description="Un manager accède toujours à tous les magasins.">
            <div class="grid gap-3 sm:grid-cols-2">
                <Checkbox v-for="s in stores" :key="s.id" v-model="form.stores" :value="s.id" :label="s.name" :description="s.code" boxed />
            </div>
            <p v-if="form.errors.stores" class="text-sm text-red-600">{{ form.errors.stores }}</p>
        </FormSection>

        <div class="sticky bottom-0 -mx-4 mt-2 flex justify-end gap-2 border-t border-slate-200 bg-slate-100/90 px-4 py-4 backdrop-blur sm:mx-0 sm:rounded-xl sm:border-0 sm:bg-transparent sm:px-0 sm:backdrop-blur-none">
            <Link :href="route('users.index')" class="btn-secondary">Annuler</Link>
            <button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
