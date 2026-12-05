<script setup>
import { colorOf } from '../Composables/format';
defineProps({ status: { type: Object, default: null }, size: { type: String, default: 'sm' } });
</script>

<template>
    <span v-if="status" class="inline-flex items-center gap-1.5 rounded-full font-medium whitespace-nowrap ring-1 ring-inset" :class="[colorOf(status.color).pill, size === 'lg' ? 'px-3 py-1 text-sm' : 'px-2.5 py-0.5 text-xs']">
        <span class="h-1.5 w-1.5 rounded-full" :class="colorOf(status.color).dot" />{{ status.name }}
    </span>
</template>
