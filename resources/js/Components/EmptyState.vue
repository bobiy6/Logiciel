<script setup>
defineProps({ icon: { type: [Object, Function], default: null }, title: { type: String, required: true }, text: { type: String, default: null } });
</script>

<template>
    <div class="flex flex-col items-center px-6 py-12 text-center">
        <div v-if="icon" class="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
            <component :is="icon" class="h-6 w-6" />
        </div>
        <p class="font-medium text-slate-900">{{ title }}</p>
        <p v-if="text" class="mt-1 text-sm text-slate-500">{{ text }}</p>
        <div class="mt-4"><slot /></div>
    </div>
</template>
