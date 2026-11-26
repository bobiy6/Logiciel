<script setup>
import { Link } from '@inertiajs/vue3';
defineProps({ links: { type: Array, required: true } });
const label = (l) => l.replace('&laquo;', '«').replace('&raquo;', '»');
</script>

<template>
    <nav v-if="links.length > 3" class="mt-4 flex flex-wrap gap-1" aria-label="Pagination">
        <template v-for="(link, i) in links" :key="i">
            <span v-if="!link.url" class="rounded-md px-3 py-2 text-sm text-slate-400">{{ label(link.label) }}</span>
            <Link
                v-else
                :href="link.url"
                preserve-scroll
                class="rounded-md px-3 py-2 text-sm"
                :class="link.active ? 'bg-brand-600 text-white' : 'bg-white text-slate-700 hover:bg-slate-100'"
            >{{ label(link.label) }}</Link>
        </template>
    </nav>
</template>
