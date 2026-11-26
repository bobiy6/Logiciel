<script setup>
import FormField from './FormField.vue';

const model = defineModel({ type: [String, Number, null] });

defineProps({
    label: { type: String, required: true },
    id: { type: String, required: true },
    error: { type: String, default: null },
    help: { type: String, default: null },
    type: { type: String, default: 'text' },
    required: { type: Boolean, default: false },
    autocomplete: { type: String, default: 'off' },
});
</script>

<template>
    <FormField :id="id" :label="label" :error="error" :help="help" :required="required">
        <input
            :id="id"
            v-model="model"
            :type="type"
            :required="required"
            :autocomplete="autocomplete"
            class="input"
            :class="{ 'border-red-400': error }"
            :aria-invalid="!!error"
        />
    </FormField>
</template>

