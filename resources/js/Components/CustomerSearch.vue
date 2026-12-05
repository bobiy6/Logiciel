<script setup>
import { ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Search, X } from '@lucide/vue';
import { api } from '../Composables/api';

/** Recherche et sélection d'un client (v-model = objet client {id, display_name, …} ou null). */
const model = defineModel({ type: Object, default: null });
defineProps({ error: String, allowClear: { type: Boolean, default: true }, placeholder: { type: String, default: 'Rechercher un client : nom, téléphone, e-mail…' } });
const q = ref('');
const results = ref([]);
let t;
watch(q, (v) => {
    clearTimeout(t);
    if (v.trim().length < 2) return (results.value = []);
    t = setTimeout(async () => (results.value = await api(route('customers.lookup', { q: v }))), 250);
});
function pick(c) {
    model.value = c;
    q.value = '';
    results.value = [];
}
</script>

<template>
    <div>
        <div v-if="model" class="flex items-start justify-between gap-4 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
            <div>
                <div class="font-semibold text-slate-900">{{ model.display_name }}</div>
                <div class="text-sm text-slate-500">{{ [model.email, model.phone, model.city].filter(Boolean).join(' · ') }}</div>
            </div>
            <button v-if="allowClear" type="button" class="btn-icon" aria-label="Changer de client" @click="model = null"><X class="h-4 w-4" /></button>
        </div>
        <div v-else class="relative">
            <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input v-model="q" class="input pl-9" :placeholder="placeholder" aria-label="Rechercher un client" />
            <ul v-if="results.length" class="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200">
                <li v-for="c in results" :key="c.id">
                    <button type="button" class="w-full px-4 py-2.5 text-left hover:bg-slate-50" @click="pick(c)">
                        <div class="font-medium text-slate-900">{{ c.display_name }}</div>
                        <div class="text-xs text-slate-500">{{ [c.phone, c.email, c.city].filter(Boolean).join(' · ') }}</div>
                    </button>
                </li>
            </ul>
            <p class="mt-2 text-xs text-slate-500">Client introuvable ? <Link :href="route('customers.create')" class="link">Créer une fiche client</Link></p>
        </div>
        <p v-if="error" class="mt-2 text-sm text-red-600">{{ error }}</p>
    </div>
</template>
