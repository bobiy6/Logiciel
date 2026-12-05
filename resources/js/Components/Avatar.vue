<script setup>
import { computed } from 'vue';

const props = defineProps({ name: { type: String, default: '' }, size: { type: String, default: 'md' } });

const palette = ['bg-indigo-100 text-indigo-700', 'bg-emerald-100 text-emerald-700', 'bg-amber-100 text-amber-800', 'bg-sky-100 text-sky-700', 'bg-rose-100 text-rose-700', 'bg-violet-100 text-violet-700', 'bg-teal-100 text-teal-700'];
const initials = computed(() => props.name.split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0].toUpperCase()).join('') || '?');
const color = computed(() => palette[[...props.name].reduce((a, c) => a + c.charCodeAt(0), 0) % palette.length]);
const sizes = { sm: 'h-8 w-8 text-xs', md: 'h-10 w-10 text-sm', lg: 'h-12 w-12 text-base' };
</script>

<template>
    <span class="inline-flex shrink-0 items-center justify-center rounded-full font-semibold" :class="[color, sizes[size]]" aria-hidden="true">{{ initials }}</span>
</template>
