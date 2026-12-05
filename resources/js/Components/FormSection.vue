<script setup>
defineProps({ title: { type: String, required: true }, description: { type: String, default: null } });
</script>

<template>
    <section class="grid gap-x-8 gap-y-4 border-b border-slate-200 py-8 first:pt-0 last:border-0 lg:grid-cols-3">
        <div>
            <h2 class="text-base font-semibold text-slate-900">{{ title }}</h2>
            <p v-if="description" class="mt-1 text-sm leading-6 text-slate-500">{{ description }}</p>
            <slot name="aside" />
        </div>
        <div class="card space-y-5 p-6 lg:col-span-2"><slot /></div>
    </section>
</template>
