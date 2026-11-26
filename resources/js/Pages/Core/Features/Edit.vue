<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import PageHeader from '../../../Components/PageHeader.vue';
import Checkbox from '../../../Components/Checkbox.vue';
import { useAuth } from '../../../Composables/useAuth';

const props = defineProps({ definitions: { type: Object, required: true }, values: { type: Object, required: true } });
const { can } = useAuth();
const form = useForm({ features: { ...props.values } });
</script>

<template>
    <Head title="Options" />
    <PageHeader title="Options activables" subtitle="Activez uniquement les modules et moyens de paiement utilisés par votre organisation." />
    <form class="card max-w-3xl divide-y divide-slate-100" @submit.prevent="form.put(route('features.update'))">
        <div v-for="(def, key) in definitions" :key="key" class="px-5 py-3">
            <Checkbox v-model="form.features[key]" :label="def.label" :description="def.description" :disabled="!can('features.update')" />
        </div>
        <div v-if="can('features.update')" class="flex justify-end p-5">
            <button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
