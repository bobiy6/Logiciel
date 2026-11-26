<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ status: { type: Number, required: true } });
const messages = {
    403: ['Accès refusé', "Vous n'avez pas le droit d'accéder à cette page."],
    404: ['Page introuvable', "Cette page n'existe pas ou n'est pas accessible."],
    500: ['Erreur serveur', "Une erreur inattendue s'est produite. Elle a été enregistrée."],
    503: ['Maintenance', 'Le logiciel est en cours de mise à jour. Réessayez dans quelques minutes.'],
};
const msg = computed(() => messages[props.status] ?? ['Erreur', '']);
</script>

<template>
    <Head :title="msg[0]" />
    <div class="card mx-auto max-w-lg p-8 text-center">
        <div class="text-5xl font-bold text-slate-300">{{ status }}</div>
        <h1 class="mt-4 text-xl font-semibold">{{ msg[0] }}</h1>
        <p class="mt-2 text-slate-600">{{ msg[1] }}</p>
        <Link :href="route('dashboard')" class="btn-primary mt-6">Retour au tableau de bord</Link>
    </div>
</template>
