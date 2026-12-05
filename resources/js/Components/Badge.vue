<script setup>
defineProps({ color: { type: String, default: 'slate' } });
const colors = {
    slate: 'bg-slate-50 text-slate-700 ring-slate-500/20',
    brand: 'bg-brand-50 text-brand-700 ring-brand-600/20',
    amber: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    emerald: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
    red: 'bg-red-50 text-red-700 ring-red-600/20',
    sky: 'bg-sky-50 text-sky-700 ring-sky-600/20',
    violet: 'bg-violet-50 text-violet-700 ring-violet-600/20',
    orange: 'bg-orange-50 text-orange-700 ring-orange-600/20',
};
</script>

<template>
    <span class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-medium ring-1 ring-inset" :class="colors[color] ?? colors.slate"><slot /></span>
</template>
