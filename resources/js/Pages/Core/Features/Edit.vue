<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { SlidersHorizontal } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Toggle from '../../../Components/Toggle.vue';
import { useAuth } from '../../../Composables/useAuth';

const props = defineProps({ definitions: { type: Object, required: true }, values: { type: Object, required: true } });
const { can } = useAuth();
const form = useForm({ features: { ...props.values } });
</script>

<template>
    <Head title="Options" />
    <PageHeader title="Options" subtitle="Activez uniquement les modules et moyens de paiement utilisés par votre organisation." :icon="SlidersHorizontal" />
    <form class="max-w-3xl" @submit.prevent="form.put(route('features.update'))">
        <div class="card divide-y divide-slate-100">
            <div v-for="(def, key) in definitions" :key="key" class="px-6 py-5">
                <Toggle v-model="form.features[key]" :label="def.label" :description="def.description" :disabled="!can('features.update')" />
            </div>
        </div>
        <div v-if="can('features.update')" class="mt-6 flex justify-end">
            <button type="submit" class="btn-primary" :disabled="form.processing">Enregistrer</button>
        </div>
    </form>
</template>
