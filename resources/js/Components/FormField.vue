<script setup>
defineProps({
    label: { type: String, required: true },
    error: { type: String, default: null },
    help: { type: String, default: null },
    required: { type: Boolean, default: false },
    id: { type: String, required: true },
});
</script>

<template>
    <div>
        <label :for="id" class="label">
            {{ label }}<span v-if="required" class="text-red-500"> *</span>
        </label>
        <slot />
        <p v-if="help && !error" class="mt-1.5 text-xs text-slate-500">{{ help }}</p>
        <p v-if="error" class="mt-1.5 text-sm text-red-600" role="alert">{{ error }}</p>
    </div>
</template>
