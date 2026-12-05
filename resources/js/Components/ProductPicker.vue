<script setup>
import { ref, watch } from 'vue';
import { Package, Search } from '@lucide/vue';
import Modal from './Modal.vue';
import { api } from '../Composables/api';
import { money } from '../Composables/format';

/** Recherche dans le catalogue (nom, référence, code-barres — compatible douchette). */
const props = defineProps({ show: Boolean, title: { type: String, default: 'Choisir un article' }, stockOnly: { type: Boolean, default: false } });
const emit = defineEmits(['close', 'pick']);
const q = ref('');
const results = ref([]);
const loading = ref(false);
let t;
async function search() {
    loading.value = true;
    const r = await api(route('products.lookup', { q: q.value }));
    results.value = props.stockOnly ? r.filter((p) => p.track_stock) : r;
    loading.value = false;
}
watch(() => props.show, (open) => { if (open) { q.value = ''; search(); } });
watch(q, () => { clearTimeout(t); t = setTimeout(search, 200); });
function onEnter() {
    if (results.value.length === 1) emit('pick', results.value[0]);
}
</script>

<template>
    <Modal :show="show" :title="title" max-width="max-w-2xl" @close="emit('close')">
        <div class="relative">
            <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input v-model="q" type="search" class="input pl-9" placeholder="Nom, référence ou code-barres (douchette)…" aria-label="Rechercher un article" autofocus @keydown.enter.prevent="onEnter" />
        </div>
        <ul class="mt-3 max-h-96 divide-y divide-slate-100 overflow-y-auto">
            <li v-for="p in results" :key="p.id">
                <button type="button" class="flex w-full items-center gap-3 rounded-lg px-2 py-2.5 text-left hover:bg-slate-50" @click="emit('pick', p)">
                    <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-sky-50 text-sky-600"><Package class="h-4 w-4" /></div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-medium text-slate-900">{{ p.name }}</div>
                        <div class="text-xs text-slate-500">{{ p.sku || '—' }}</div>
                    </div>
                    <div class="text-right text-sm">
                        <div class="font-semibold tabular-nums">{{ money(p.price) }}</div>
                        <div v-if="p.track_stock" class="text-xs" :class="p.available > 0 ? 'text-emerald-600' : 'text-red-600'">{{ p.available > 0 ? `${p.available} dispo` : 'Rupture' }}</div>
                    </div>
                </button>
            </li>
            <li v-if="!loading && !results.length" class="py-8 text-center text-sm text-slate-500">Aucun article trouvé.</li>
        </ul>
    </Modal>
</template>
