<script setup>
import TextInput from './TextInput.vue';
import FormField from './FormField.vue';

const form = defineModel({ type: Object, required: true });
defineProps({ types: { type: Object, required: true }, errors: { type: Object, default: () => ({}) } });
</script>

<template>
    <div class="space-y-4">
        <FormField id="device_type" label="Type d'appareil" required :error="errors.type">
            <select id="device_type" v-model="form.type" class="input">
                <option v-for="(label, key) in types" :key="key" :value="key">{{ label }}</option>
            </select>
        </FormField>
        <div class="grid gap-4 sm:grid-cols-2">
            <TextInput id="device_brand" v-model="form.brand" label="Marque" :error="errors.brand" />
            <TextInput id="device_model" v-model="form.model" label="Modèle" :error="errors.model" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <TextInput id="device_serial" v-model="form.serial_number" label="Numéro de série" :error="errors.serial_number" />
            <TextInput v-if="['smartphone', 'tablet', 'watch'].includes(form.type)" id="device_imei" v-model="form.imei" label="IMEI" help="*#06# sur le téléphone" :error="errors.imei" />
            <TextInput v-else id="device_color" v-model="form.color" label="Couleur" :error="errors.color" />
        </div>
    </div>
</template>
