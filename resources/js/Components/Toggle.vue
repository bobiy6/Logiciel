<script setup>
const model = defineModel({ type: Boolean });
defineProps({ label: { type: String, required: true }, description: { type: String, default: null }, disabled: { type: Boolean, default: false } });
</script>

<template>
    <label class="flex cursor-pointer items-center justify-between gap-6" :class="{ 'cursor-not-allowed opacity-60': disabled }">
        <span class="min-w-0">
            <span class="block text-sm font-medium text-slate-900">{{ label }}</span>
            <span v-if="description" class="mt-0.5 block text-sm text-slate-500">{{ description }}</span>
        </span>
        <span class="relative inline-flex shrink-0">
            <input v-model="model" type="checkbox" class="peer sr-only" :disabled="disabled" role="switch" />
            <span class="h-6 w-11 rounded-full bg-slate-200 transition peer-checked:bg-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 peer-focus-visible:ring-offset-2" />
            <span class="absolute top-0.5 left-0.5 h-5 w-5 rounded-full bg-white shadow transition peer-checked:translate-x-5" />
        </span>
    </label>
</template>
