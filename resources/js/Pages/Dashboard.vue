<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import {
    Activity, ArrowRight, Camera, Clock, ContactRound, KeyRound, PenLine, ShieldCheck, Smartphone, Store, Ticket, UserPlus, Users,
} from '@lucide/vue';
import Avatar from '../Components/Avatar.vue';
import Badge from '../Components/Badge.vue';
import EmptyState from '../Components/EmptyState.vue';
import { formatDateTime, useAuth } from '../Composables/useAuth';
import { actorName, auditLabel } from '../Composables/auditLabels';

const props = defineProps({ stats: { type: Object, required: true }, recentActivity: { type: Array, default: () => [] } });
const { auth, can } = useAuth();

const hour = new Date().getHours();
const greeting = hour < 12 ? 'Bonjour' : hour < 18 ? 'Bon après-midi' : 'Bonsoir';
const firstName = computed(() => auth.value.user.name.split(' ')[0]);
const today = new Intl.DateTimeFormat('fr-BE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(new Date());

const cards = computed(() => [
    { label: 'Magasins actifs', value: props.stats.stores, icon: Store, color: 'bg-brand-50 text-brand-600', route: can('stores.view') ? 'stores.index' : null },
    { label: 'Utilisateurs actifs', value: props.stats.users, icon: Users, color: 'bg-emerald-50 text-emerald-600', route: can('users.view') ? 'users.index' : null },
    { label: 'Grades', value: props.stats.roles, icon: ShieldCheck, color: 'bg-amber-50 text-amber-600', route: can('roles.view') ? 'roles.index' : null },
    { label: "Actions aujourd'hui", value: props.stats.actions_today ?? '—', icon: Activity, color: 'bg-sky-50 text-sky-600', route: can('audit.view') ? 'audit.index' : null },
]);

const upcoming = [
    { icon: Ticket, title: 'Tickets de réparation', text: 'Statuts, notes, bon de dépôt avec QR code' },
    { icon: ContactRound, title: 'Clients et appareils', text: 'Historique par numéro de série ou IMEI' },
    { icon: Camera, title: "Checklist et photos d'entrée", text: "État de l'appareil constaté au dépôt" },
    { icon: PenLine, title: 'Signature sur tablette', text: 'Au dépôt et à la restitution' },
    { icon: KeyRound, title: 'Code de déverrouillage', text: 'Chiffré, effacé à la clôture' },
    { icon: Smartphone, title: 'Portail client', text: 'Suivi de la réparation en ligne' },
];
</script>

<template>
    <Head title="Tableau de bord" />

    <!-- Bandeau d'accueil -->
    <div class="relative mb-8 overflow-hidden rounded-2xl bg-gradient-to-br from-brand-600 via-brand-700 to-brand-900 px-6 py-8 text-white shadow-lg shadow-brand-900/20 sm:px-8">
        <div class="absolute -top-16 -right-16 h-56 w-56 rounded-full bg-white/10 blur-2xl" />
        <div class="absolute -bottom-20 left-1/3 h-48 w-48 rounded-full bg-brand-400/20 blur-2xl" />
        <div class="relative flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-medium text-brand-200 first-letter:uppercase">{{ today }}</p>
                <h1 class="mt-1 text-3xl font-bold tracking-tight">{{ greeting }}, {{ firstName }}</h1>
                <p class="mt-2 max-w-xl text-brand-100">
                    <template v-if="auth.current_store">Vous travaillez sur le magasin <strong class="text-white">{{ auth.current_store.name }}</strong>.</template>
                    <template v-else>Bienvenue dans votre espace de gestion.</template>
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link v-if="can('users.create')" :href="route('users.create')" class="btn bg-white text-brand-700 shadow-sm hover:bg-brand-50">
                    <UserPlus class="h-4 w-4" /> Ajouter un utilisateur
                </Link>
                <Link v-if="can('stores.create')" :href="route('stores.create')" class="btn bg-white/10 text-white ring-1 ring-white/20 hover:bg-white/20">
                    <Store class="h-4 w-4" /> Nouveau magasin
                </Link>
            </div>
        </div>
    </div>

    <!-- Indicateurs -->
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <component
            :is="c.route ? Link : 'div'"
            v-for="c in cards"
            :key="c.label"
            :href="c.route ? route(c.route) : undefined"
            class="card group flex items-center gap-4 p-5 transition"
            :class="{ 'hover:shadow-md hover:ring-slate-300': c.route }"
        >
            <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl" :class="c.color">
                <component :is="c.icon" class="h-6 w-6" :stroke-width="1.75" />
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-sm text-slate-500">{{ c.label }}</div>
                <div class="text-2xl font-bold tracking-tight text-slate-900">{{ c.value }}</div>
            </div>
            <ArrowRight v-if="c.route" class="h-4 w-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500" />
        </component>
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-5">
        <!-- Activité récente -->
        <section class="card lg:col-span-3">
            <div class="card-header">
                <h2 class="card-title">Activité récente</h2>
                <Link v-if="can('audit.view')" :href="route('audit.index')" class="link text-sm">Tout voir</Link>
            </div>
            <ul v-if="recentActivity.length" class="divide-y divide-slate-100">
                <li v-for="a in recentActivity" :key="a.id" class="flex items-center gap-4 px-6 py-3.5">
                    <Avatar :name="actorName(a.user_name)" size="sm" />
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm text-slate-900">
                            <span class="font-medium">{{ actorName(a.user_name) }}</span>
                            <span v-if="a.subject_label" class="text-slate-500"> · {{ a.subject_label }}</span>
                        </div>
                        <div class="mt-0.5 flex items-center gap-1.5 text-xs text-slate-500">
                            <Clock class="h-3 w-3" />{{ formatDateTime(a.created_at) }}
                        </div>
                    </div>
                    <Badge :color="auditLabel(a.action).color">{{ auditLabel(a.action).label }}</Badge>
                </li>
            </ul>
            <EmptyState v-else :icon="Activity" title="Aucune activité à afficher" :text="can('audit.view') ? 'Les actions importantes apparaîtront ici.' : 'Le journal est réservé aux personnes autorisées.'" />
        </section>

        <!-- Prochainement -->
        <section class="card lg:col-span-2">
            <div class="card-header">
                <h2 class="card-title">Bientôt disponible</h2>
                <Badge color="brand">Atelier</Badge>
            </div>
            <ul class="space-y-1 p-3">
                <li v-for="u in upcoming" :key="u.title" class="flex items-start gap-3 rounded-xl p-3">
                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                        <component :is="u.icon" class="h-[18px] w-[18px]" :stroke-width="1.75" />
                    </div>
                    <div>
                        <div class="text-sm font-medium text-slate-900">{{ u.title }}</div>
                        <div class="text-xs text-slate-500">{{ u.text }}</div>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
