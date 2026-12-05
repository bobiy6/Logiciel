<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ArrowLeft, FileQuestion, ServerCrash, ShieldAlert, Wrench } from '@lucide/vue';

const props = defineProps({ status: { type: Number, required: true } });
const messages = {
    403: ['Accès refusé', "Vous n'avez pas le droit d'accéder à cette page. Demandez à un manager si vous pensez que c'est une erreur.", ShieldAlert],
    404: ['Page introuvable', "Cette page n'existe pas ou n'est pas accessible.", FileQuestion],
    500: ['Erreur serveur', "Une erreur inattendue s'est produite. Elle a été enregistrée.", ServerCrash],
    503: ['Maintenance', 'Le logiciel est en cours de mise à jour. Réessayez dans quelques minutes.', Wrench],
};
const msg = computed(() => messages[props.status] ?? ['Erreur', '', ServerCrash]);
</script>

<template>
    <Head :title="msg[0]" />
    <div class="flex min-h-[60vh] items-center justify-center">
        <div class="max-w-md text-center">
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-brand-50 text-brand-600 ring-8 ring-brand-50/50">
                <component :is="msg[2]" class="h-8 w-8" :stroke-width="1.75" />
            </div>
            <p class="mt-6 text-sm font-semibold text-brand-600">Erreur {{ status }}</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-900">{{ msg[0] }}</h1>
            <p class="mt-3 text-slate-500">{{ msg[1] }}</p>
            <Link :href="route('dashboard')" class="btn-primary mt-8"><ArrowLeft class="h-4 w-4" /> Retour au tableau de bord</Link>
        </div>
    </div>
</template>
