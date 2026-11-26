<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { useAuth } from '../Composables/useAuth';

const page = usePage();
const { auth, can } = useAuth();
const mobileOpen = ref(false);
const flashVisible = ref(true);

watch(() => page.props.flash, () => (flashVisible.value = true), { deep: true });
router.on('navigate', () => (mobileOpen.value = false));

const navigation = computed(() => [
    { section: null, items: [{ label: 'Tableau de bord', route: 'dashboard', icon: '▦', show: true }] },
    {
        section: 'Administration',
        items: [
            { label: 'Organisation', route: 'organization.edit', icon: '🏢', show: can('organization.view') },
            { label: 'Magasins', route: 'stores.index', icon: '🏬', show: can('stores.view') },
            { label: 'Utilisateurs', route: 'users.index', icon: '👥', show: can('users.view') },
            { label: 'Grades et permissions', route: 'roles.index', icon: '🔐', show: can('roles.view') },
            { label: 'Options', route: 'features.edit', icon: '⚙', show: can('features.view') },
            { label: "Journal d'audit", route: 'audit.index', icon: '📜', show: can('audit.view') },
        ],
    },
].map((s) => ({ ...s, items: s.items.filter((i) => i.show) })).filter((s) => s.items.length));

const isActive = (name) => route().current(name) || route().current(name.replace(/\.(index|edit)$/, '.*'));

function switchStore(event) {
    router.put(route('current-store.update'), { store_id: Number(event.target.value) }, { preserveScroll: true });
}
</script>

<template>
    <div class="min-h-screen lg:flex">
        <!-- Barre latérale -->
        <aside
            class="fixed inset-y-0 left-0 z-40 w-72 -translate-x-full transform border-r border-slate-200 bg-white transition lg:static lg:translate-x-0"
            :class="{ 'translate-x-0': mobileOpen }"
        >
            <div class="flex h-16 items-center gap-3 border-b border-slate-200 px-5">
                <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-600 font-bold text-white">{{ page.props.app.name.charAt(0) }}</div>
                <div class="min-w-0">
                    <div class="truncate font-semibold text-slate-900">{{ page.props.app.name }}</div>
                    <div class="truncate text-xs text-slate-500">{{ auth?.organization?.name }}</div>
                </div>
            </div>

            <div v-if="auth?.stores?.length" class="border-b border-slate-200 p-4">
                <label for="store-switch" class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Magasin actif</label>
                <select id="store-switch" class="input" :value="auth.current_store?.id" @change="switchStore">
                    <option v-for="s in auth.stores" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
            </div>

            <nav class="space-y-6 p-4" aria-label="Navigation principale">
                <div v-for="section in navigation" :key="section.section ?? 'main'">
                    <div v-if="section.section" class="mb-2 px-3 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ section.section }}</div>
                    <Link
                        v-for="item in section.items"
                        :key="item.route"
                        :href="route(item.route)"
                        class="flex min-h-11 items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium"
                        :class="isActive(item.route) ? 'bg-brand-50 text-brand-700' : 'text-slate-700 hover:bg-slate-100'"
                    >
                        <span class="w-5 text-center" aria-hidden="true">{{ item.icon }}</span>{{ item.label }}
                    </Link>
                </div>
            </nav>
        </aside>
        <div v-if="mobileOpen" class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden" @click="mobileOpen = false" />

        <!-- Contenu -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6">
                <button class="btn-secondary lg:hidden" type="button" aria-label="Ouvrir le menu" @click="mobileOpen = true">☰</button>
                <div class="hidden text-sm text-slate-500 lg:block">{{ auth?.current_store?.name }}</div>
                <div class="flex items-center gap-3">
                    <span class="hidden text-sm text-slate-700 sm:inline">{{ auth?.user?.name }}</span>
                    <Link :href="route('logout')" method="post" as="button" class="btn-secondary">Déconnexion</Link>
                </div>
            </header>

            <main class="mx-auto w-full max-w-7xl flex-1 p-4 sm:p-6 lg:p-8">
                <div v-if="flashVisible && page.props.flash?.success" class="mb-4 flex items-start justify-between rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800" role="status">
                    {{ page.props.flash.success }}<button type="button" aria-label="Fermer" @click="flashVisible = false">✕</button>
                </div>
                <div v-if="flashVisible && page.props.flash?.error" class="mb-4 flex items-start justify-between rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                    {{ page.props.flash.error }}<button type="button" aria-label="Fermer" @click="flashVisible = false">✕</button>
                </div>
                <slot />
            </main>
        </div>
    </div>
</template>
