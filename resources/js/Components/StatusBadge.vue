<script setup>
defineProps({ active: { type: Boolean, required: true }, on: { type: String, default: 'Actif' }, off: { type: String, default: 'Inactif' } });
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset"
        :class="active ? 'bg-emerald-50 text-emerald-700 ring-emerald-600/20' : 'bg-slate-50 text-slate-600 ring-slate-500/20'"
    >
        <span class="h-1.5 w-1.5 rounded-full" :class="active ? 'bg-emerald-500' : 'bg-slate-400'" />
        {{ active ? on : off }}
    </span>
</template>
