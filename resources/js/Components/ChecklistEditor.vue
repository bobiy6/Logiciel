<script setup>
const items = defineModel({ type: Array, required: true });
defineProps({ states: { type: Object, required: true }, readonly: { type: Boolean, default: false } });
const style = { ok: 'bg-emerald-600 text-white', ko: 'bg-red-600 text-white', na: 'bg-slate-500 text-white' };
</script>

<template>
    <ul class="divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
        <li v-for="(item, i) in items" :key="i" class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center">
            <span class="flex-1 text-sm font-medium text-slate-800">{{ item.label }}</span>
            <div class="inline-flex overflow-hidden rounded-lg ring-1 ring-slate-200">
                <button v-for="(label, key) in states" :key="key" type="button" :disabled="readonly"
                    class="px-3 py-1.5 text-xs font-semibold transition" :class="item.state === key ? style[key] : 'bg-white text-slate-600 hover:bg-slate-50'"
                    @click="item.state = key">{{ label }}</button>
            </div>
            <input v-if="item.state === 'ko' && !readonly" v-model="item.note" class="input py-1.5 sm:w-56" placeholder="Précisez le défaut…" />
            <span v-else-if="item.note" class="text-xs text-red-700 sm:w-56">{{ item.note }}</span>
        </li>
    </ul>
</template>
