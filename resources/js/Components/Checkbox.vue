<script setup>
const model = defineModel({ type: [Boolean, Array] });
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], default: null },
    description: { type: String, default: null },
    disabled: { type: Boolean, default: false },
});
</script>

<template>
    <label class="flex cursor-pointer items-start gap-3 rounded-lg p-1" :class="{ 'cursor-not-allowed opacity-60': disabled }">
        <input v-model="model" type="checkbox" :value="value" :disabled="disabled" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-brand-600 focus:ring-brand-500" />
        <span>
            <span class="block text-sm font-medium text-slate-800">{{ label }}</span>
            <span v-if="description" class="block text-xs text-slate-500">{{ description }}</span>
        </span>
    </label>
</template>
