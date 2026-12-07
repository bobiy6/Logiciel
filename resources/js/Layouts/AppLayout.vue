<script setup>
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Building2, CheckCircle2, ChevronDown, AlertCircle, LayoutDashboard, LogOut, Menu, Package, Receipt,
    ScrollText, ShieldCheck, SlidersHorizontal, Store, Ticket, Users, Wrench, X, ContactRound, ShoppingCart, Smartphone, Plus, FileText, BookOpenCheck, Calculator, BadgeEuro, Truck, HandCoins, Boxes, MonitorSmartphone, Coins, FileSignature, CalendarDays, MessageSquareText, UserCog,
} from '@lucide/vue';
import Avatar from '../Components/Avatar.vue';
import { useAuth } from '../Composables/useAuth';

const page = usePage();
const { auth, can, feature } = useAuth();
const mobileOpen = ref(false);
const userMenu = ref(false);
const flashVisible = ref(true);

watch(() => page.props.flash, () => (flashVisible.value = true), { deep: true });
router.on('navigate', () => { mobileOpen.value = false; userMenu.value = false; });

const navigation = computed(() => [
    { section: null, items: [{ label: 'Tableau de bord', route: 'dashboard', icon: LayoutDashboard, show: true }] },
    {
        section: 'Atelier',
        items: [
            { label: 'Tickets', route: 'tickets.index', icon: Ticket, show: can('tickets.view') },
            { label: 'Clients', route: 'customers.index', icon: ContactRound, show: can('customers.view') },
            { label: 'Appareils', route: 'devices.index', icon: Smartphone, show: can('devices.view') },
        ],
    },
    {
        section: 'Ventes',
        items: [
            { label: 'Devis', route: 'quotes.index', icon: FileText, show: can('quotes.view') && feature('quotes') },
            { label: 'Factures', route: 'invoices.index', icon: Receipt, show: can('invoices.view') || can('credit_notes.view') },
            { label: 'Catalogue', route: 'products.index', icon: BookOpenCheck, show: can('products.view') },
            { label: 'Comptabilité', route: 'accounting.index', icon: Calculator, show: can('accounting.view') },
        ],
    },
    {
        section: 'Caisse et fidélité',
        items: [
            { label: 'Caisse', route: 'pos.terminal', match: 'pos.*', icon: MonitorSmartphone, show: can('pos.view') && feature('pos') },
            { label: 'Points', route: 'points.index', icon: Coins, show: can('points.view') && feature('points') },
            { label: 'Contrats', route: 'contracts.index', icon: FileSignature, show: can('contracts.view') && feature('contracts') },
        ],
    },
    {
        section: 'Relation client',
        items: [
            { label: 'Rendez-vous', route: 'appointments.index', icon: CalendarDays, show: can('appointments.view') && feature('appointments') },
            { label: 'SMS et avis', route: 'messages.index', icon: MessageSquareText, show: can('messages.view') && (feature('sms') || feature('reviews')) },
        ],
    },
    {
        section: 'Stock et achats',
        items: [
            { label: 'Stock', route: 'stock.index', icon: Package, show: can('stock.view') && feature('stock') },
            { label: 'Commandes', route: 'purchases.index', icon: ShoppingCart, show: can('purchases.view') && feature('purchases') },
            { label: 'Fournisseurs', route: 'suppliers.index', icon: Truck, show: can('suppliers.view') && feature('purchases') },
            { label: 'Rachats', route: 'buybacks.index', icon: HandCoins, show: can('buybacks.view') && feature('buybacks') },
        ],
    },
    {
        section: 'Administration',
        items: [
            { label: 'Organisation', route: 'organization.edit', icon: Building2, show: can('organization.view') },
            { label: 'Magasins', route: 'stores.index', icon: Store, show: can('stores.view') },
            { label: 'Utilisateurs', route: 'users.index', icon: Users, show: can('users.view') },
            { label: 'Grades et permissions', route: 'roles.index', icon: ShieldCheck, show: can('roles.view') },
            { label: "Réglages de l'atelier", route: 'workshop.settings', icon: Wrench, show: can('ticket_statuses.view') },
            { label: 'Réglages des ventes', route: 'sales.settings', icon: BadgeEuro, show: can('settings.view') },
            { label: 'Réglages du stock', route: 'inventory.settings', icon: Boxes, show: can('settings.view') && (feature('stock') || feature('buybacks')) },
            { label: 'Options', route: 'features.edit', icon: SlidersHorizontal, show: can('features.view') },
            { label: "Journal d'audit", route: 'audit.index', icon: ScrollText, show: can('audit.view') },
        ],
    },
].map((s) => ({ ...s, items: s.items.filter((i) => i.show) })).filter((s) => s.items.length));

const isActive = (name) => name && (route().current(name) || route().current(name.replace(/\.(index|edit)$/, '.*')));

function switchStore(event) {
    router.put(route('current-store.update'), { store_id: Number(event.target.value) }, { preserveScroll: true });
}
</script>

<template>
    <div class="min-h-screen lg:flex">
        <!-- Barre latérale -->
        <aside
            class="theme-sidebar fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full transform flex-col bg-slate-950 text-slate-300 transition duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
            :class="{ 'translate-x-0': mobileOpen }"
        >
            <div class="flex h-16 shrink-0 items-center gap-3 px-6">
                <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brand-700 text-white shadow-lg shadow-brand-900/40">
                    <Wrench class="h-5 w-5" :stroke-width="2.25" />
                </div>
                <div class="min-w-0 flex-1">
                    <div class="truncate text-base font-bold tracking-tight text-white">{{ page.props.app.name }}</div>
                    <div class="truncate text-xs text-slate-400">{{ auth?.organization?.name }}</div>
                </div>
                <button class="btn-icon text-slate-400 hover:bg-white/10 hover:text-white lg:hidden" type="button" aria-label="Fermer le menu" @click="mobileOpen = false">
                    <X class="h-5 w-5" />
                </button>
            </div>

            <div v-if="auth?.stores?.length" class="px-4 pt-2 pb-4">
                <label for="store-switch" class="mb-1.5 block px-2 text-[11px] font-semibold tracking-wider text-slate-500 uppercase">Magasin actif</label>
                <div class="relative">
                    <Store class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <select
                        id="store-switch"
                        class="block w-full appearance-none rounded-lg border-0 bg-white/5 py-2 pr-8 pl-9 text-sm font-medium text-white ring-1 ring-white/10 focus:ring-2 focus:ring-brand-500"
                        :value="auth.current_store?.id"
                        @change="switchStore"
                    >
                        <option v-for="s in auth.stores" :key="s.id" :value="s.id" class="text-slate-900">{{ s.name }}</option>
                    </select>
                </div>
            </div>

            <nav class="flex-1 space-y-6 overflow-y-auto px-4 pb-6" aria-label="Navigation principale">
                <div v-for="section in navigation" :key="section.section ?? 'main'">
                    <div v-if="section.section" class="mb-1.5 px-3 text-[11px] font-semibold tracking-wider text-slate-500 uppercase">{{ section.section }}</div>
                    <ul class="space-y-0.5">
                        <li v-for="item in section.items" :key="item.label">
                            <span v-if="item.soon" class="flex min-h-10 cursor-default items-center gap-3 rounded-lg px-3 py-2 text-sm text-slate-500" title="Disponible dans une prochaine version">
                                <component :is="item.icon" class="h-[18px] w-[18px]" :stroke-width="1.75" />
                                <span class="flex-1">{{ item.label }}</span>
                                <span class="rounded-full bg-white/5 px-2 py-0.5 text-[10px] font-medium text-slate-400">Bientôt</span>
                            </span>
                            <Link
                                v-else
                                :href="route(item.route)"
                                class="group flex min-h-10 items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition"
                                :class="isActive(item.match ?? item.route) ? 'bg-white/10 text-white' : 'text-slate-300 hover:bg-white/5 hover:text-white'"
                            >
                                <component :is="item.icon" class="h-[18px] w-[18px]" :class="isActive(item.match ?? item.route) ? 'text-brand-400' : 'text-slate-400 group-hover:text-slate-200'" :stroke-width="1.75" />
                                {{ item.label }}
                            </Link>
                        </li>
                    </ul>
                </div>
            </nav>

            <div class="shrink-0 border-t border-white/10 p-4">
                <div class="flex items-center gap-3 rounded-lg px-2 py-1">
                    <Link :href="route('account.edit')" class="flex min-w-0 flex-1 items-center gap-3 rounded-lg hover:opacity-90" title="Mon compte">
                        <Avatar :name="auth?.user?.name ?? ''" size="sm" />
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium text-white">{{ auth?.user?.name }}</div>
                            <div class="truncate text-xs text-slate-400">{{ auth?.user?.email }}</div>
                        </div>
                    </Link>
                    <Link :href="route('logout')" method="post" as="button" class="btn-icon text-slate-400 hover:bg-white/10 hover:text-white" aria-label="Déconnexion" title="Déconnexion">
                        <LogOut class="h-4 w-4" />
                    </Link>
                </div>
            </div>
        </aside>
        <div v-if="mobileOpen" class="fixed inset-0 z-30 bg-slate-950/60 backdrop-blur-sm lg:hidden" @click="mobileOpen = false" />

        <!-- Contenu -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-20 flex h-16 shrink-0 items-center gap-4 border-b border-slate-200 bg-white/80 px-4 backdrop-blur-md sm:px-6 lg:px-8">
                <button class="btn-icon -ml-2 lg:hidden" type="button" aria-label="Ouvrir le menu" @click="mobileOpen = true">
                    <Menu class="h-5 w-5" />
                </button>
                <div class="flex min-w-0 flex-1 items-center gap-2 text-sm">
                    <span class="hidden truncate text-slate-500 sm:inline">{{ auth?.organization?.name }}</span>
                    <span v-if="auth?.current_store" class="hidden text-slate-300 sm:inline">/</span>
                    <span v-if="auth?.current_store" class="inline-flex items-center gap-1.5 truncate rounded-full bg-slate-100 px-3 py-1 font-medium text-slate-700">
                        <Store class="h-3.5 w-3.5 text-slate-500" />{{ auth.current_store.name }}
                    </span>
                </div>

                <Link v-if="can('tickets.create')" :href="route('tickets.create')" class="btn-primary hidden sm:inline-flex"><Plus class="h-4 w-4" /> Nouveau ticket</Link>
                <Link v-if="can('tickets.create')" :href="route('tickets.create')" class="btn-icon bg-brand-600 text-white hover:bg-brand-700 hover:text-white sm:hidden" aria-label="Nouveau ticket"><Plus class="h-5 w-5" /></Link>
                <div class="relative">
                    <button type="button" class="flex items-center gap-2 rounded-full py-1 pr-2 pl-1 transition hover:bg-slate-100" :aria-expanded="userMenu" @click="userMenu = !userMenu">
                        <Avatar :name="auth?.user?.name ?? ''" size="sm" />
                        <span class="hidden text-sm font-medium text-slate-700 sm:inline">{{ auth?.user?.name }}</span>
                        <ChevronDown class="h-4 w-4 text-slate-400" />
                    </button>
                    <div v-if="userMenu" class="fixed inset-0 z-10" @click="userMenu = false" />
                    <div v-if="userMenu" class="absolute right-0 z-20 mt-2 w-64 overflow-hidden rounded-xl bg-white shadow-lg ring-1 ring-slate-200">
                        <div class="border-b border-slate-100 px-4 py-3">
                            <div class="text-sm font-semibold text-slate-900">{{ auth?.user?.name }}</div>
                            <div class="truncate text-xs text-slate-500">{{ auth?.user?.email }}</div>
                            <div v-if="auth?.is_manager" class="mt-2 inline-flex rounded-md bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700">Manager</div>
                        </div>
                        <Link :href="route('account.edit')" class="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm text-slate-700 hover:bg-slate-50">
                            <UserCog class="h-4 w-4 text-slate-400" /> Mon compte
                        </Link>
                        <Link :href="route('logout')" method="post" as="button" class="flex w-full items-center gap-2 border-t border-slate-100 px-4 py-2.5 text-left text-sm text-slate-700 hover:bg-slate-50">
                            <LogOut class="h-4 w-4 text-slate-400" /> Déconnexion
                        </Link>
                    </div>
                </div>
            </header>

            <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-8 sm:px-6 lg:px-8">
                <Transition enter-from-class="opacity-0 -translate-y-1" enter-active-class="transition duration-200">
                    <div v-if="flashVisible && page.props.flash?.success" class="mb-6 flex items-start gap-3 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800 ring-1 ring-emerald-600/20" role="status">
                        <CheckCircle2 class="mt-0.5 h-5 w-5 shrink-0 text-emerald-500" />
                        <span class="flex-1">{{ page.props.flash.success }}</span>
                        <button type="button" class="text-emerald-600 hover:text-emerald-800" aria-label="Fermer" @click="flashVisible = false"><X class="h-4 w-4" /></button>
                    </div>
                </Transition>
                <div v-if="flashVisible && page.props.flash?.error" class="mb-6 flex items-start gap-3 rounded-xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-600/20" role="alert">
                    <AlertCircle class="mt-0.5 h-5 w-5 shrink-0 text-red-500" />
                    <span class="flex-1">{{ page.props.flash.error }}</span>
                    <button type="button" class="text-red-600 hover:text-red-800" aria-label="Fermer" @click="flashVisible = false"><X class="h-4 w-4" /></button>
                </div>
                <slot />
            </main>

            <footer class="px-4 py-6 text-center text-xs text-slate-400 sm:px-6 lg:px-8">
                {{ page.props.app.name }} · Gestion d'atelier de réparation
            </footer>
        </div>
    </div>
</template>
