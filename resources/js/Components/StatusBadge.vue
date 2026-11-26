<script setup>
defineProps({ active: { type: Boolean, required: true }, on: { type: String, default: 'Actif' }, off: { type: String, default: 'Inactif' } });
</script>

<template>
    <span
        class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium"
        :class="active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600'"
    >{{ active ? on : off }}</span>
</template>
