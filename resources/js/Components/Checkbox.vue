<script setup>
const model = defineModel({ type: [Boolean, Array] });
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], default: null },
    description: { type: String, default: null },
    disabled: { type: Boolean, default: false },
    boxed: { type: Boolean, default: false },
});
</script>

<template>
    <label
        class="flex cursor-pointer items-start gap-3"
        :class="[
            { 'cursor-not-allowed opacity-60': disabled },
            boxed ? 'rounded-xl p-4 ring-1 ring-slate-200 transition hover:bg-slate-50 has-[:checked]:bg-brand-50/60 has-[:checked]:ring-brand-300' : 'py-1',
        ]"
    >
        <input v-model="model" type="checkbox" :value="value" :disabled="disabled" class="mt-0.5 h-4.5 w-4.5 rounded border-slate-300 text-brand-600 focus:ring-brand-600" />
        <span class="min-w-0">
            <span class="block text-sm font-medium text-slate-900">{{ label }}</span>
            <span v-if="description" class="mt-0.5 block text-xs leading-5 text-slate-500">{{ description }}</span>
        </span>
    </label>
</template>
