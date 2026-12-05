<script setup>
import { computed } from 'vue';
const model = defineModel({ type: String, default: '' });
const seq = computed(() => (model.value ? model.value.split('-').map(Number) : []));
function tap(n) {
    if (seq.value.includes(n)) return;
    model.value = [...seq.value, n].join('-');
}
const coords = (n) => [((n - 1) % 3) * 60 + 30, Math.floor((n - 1) / 3) * 60 + 30];
</script>

<template>
    <div class="flex items-center gap-4">
        <svg viewBox="0 0 180 180" class="h-44 w-44 rounded-xl bg-slate-900 p-1 select-none">
            <polyline :points="seq.map((n) => coords(n).join(',')).join(' ')" fill="none" stroke="#818cf8" stroke-width="6" stroke-linecap="round" stroke-linejoin="round" />
            <g v-for="n in 9" :key="n" class="cursor-pointer" @click="tap(n)">
                <circle :cx="coords(n)[0]" :cy="coords(n)[1]" r="22" fill="transparent" />
                <circle :cx="coords(n)[0]" :cy="coords(n)[1]" :r="seq.includes(n) ? 11 : 7" :fill="seq.includes(n) ? '#6366f1' : '#475569'" />
                <text v-if="seq.includes(n)" :x="coords(n)[0]" :y="coords(n)[1] + 4" text-anchor="middle" font-size="10" fill="white" font-weight="700">{{ seq.indexOf(n) + 1 }}</text>
            </g>
        </svg>
        <div class="text-sm text-slate-600">
            <p>Touchez les points dans l'ordre du schéma.</p>
            <p class="mt-1 font-mono text-slate-900">{{ model || '—' }}</p>
            <button type="button" class="mt-2 text-xs font-medium text-brand-600 hover:underline" @click="model = ''">Recommencer</button>
        </div>
    </div>
</template>
