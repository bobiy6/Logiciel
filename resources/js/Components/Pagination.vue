<script setup>
import { Link } from '@inertiajs/vue3';
defineProps({ links: { type: Array, required: true } });
const label = (l) => l.replace('&laquo;', '‹').replace('&raquo;', '›');
</script>

<template>
    <nav v-if="links.length > 3" class="mt-6 flex flex-wrap justify-center gap-1" aria-label="Pagination">
        <template v-for="(link, i) in links" :key="i">
            <span v-if="!link.url" class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg px-3 text-sm text-slate-400">{{ label(link.label) }}</span>
            <Link
                v-else
                :href="link.url"
                preserve-scroll
                class="inline-flex h-9 min-w-9 items-center justify-center rounded-lg px-3 text-sm font-medium"
                :class="link.active ? 'bg-brand-600 text-white shadow-sm' : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50'"
            >{{ label(link.label) }}</Link>
        </template>
    </nav>
</template>
