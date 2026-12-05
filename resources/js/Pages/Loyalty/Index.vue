<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Coins, Download, Gift, Search, Settings2, TrendingDown, TrendingUp, Users } from '@lucide/vue';
import PageHeader from '../../Components/PageHeader.vue';
import Pagination from '../../Components/Pagination.vue';
import Modal from '../../Components/Modal.vue';
import EmptyState from '../../Components/EmptyState.vue';
import { useAuth, formatDateTime } from '../../Composables/useAuth';
import { money } from '../../Composables/format';

const props = defineProps({ customers: Object, transactions: Array, stats: Object, packs: Array, settings: Object, filters: Object, canSettings: Boolean });
const { can } = useAuth();
const search = ref(props.filters.search ?? '');
let t;
watch(search, (v) => { clearTimeout(t); t = setTimeout(() => router.get(route('points.index'), v ? { search: v } : {}, { preserveState: true, replace: true }), 300); });
const fmt = (n) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: 2 }).format(n);

const editing = ref(false);
const form = useForm({ point_value: props.settings.point_value, expiry_months: props.settings.expiry_months ?? '' });
const save = () => form.transform((d) => ({ ...d, expiry_months: d.expiry_months || null })).put(route('points.settings'), { preserveScroll: true, onSuccess: () => (editing.value = false) });
</script>

<template>
    <Head title="Points" />
    <PageHeader title="Points de fidélité" :subtitle="`1 point = ${money(settings.point_value)}. Packs vendus sur facture ou en caisse, utilisables pour les services payables en points.`" :icon="Coins">
        <a v-if="can('points.export')" :href="route('points.export')" class="btn-secondary"><Download class="h-4 w-4" /> Exporter</a>
        <button v-if="canSettings" type="button" class="btn-secondary" @click="editing = true"><Settings2 class="h-4 w-4" /> Réglages</button>
    </PageHeader>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-violet-50 text-violet-600"><Coins class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ fmt(stats.outstanding) }}</div><div class="text-sm text-slate-500">points en circulation ({{ money(stats.outstanding * settings.point_value) }})</div></div></div>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-sky-50 text-sky-600"><Users class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ stats.holders }}</div><div class="text-sm text-slate-500">clients avec un solde</div></div></div>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600"><TrendingUp class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ fmt(stats.sold_month) }}</div><div class="text-sm text-slate-500">points vendus ce mois</div></div></div>
        <div class="card flex items-center gap-4 p-5"><div class="flex h-10 w-10 items-center justify-center rounded-lg bg-orange-50 text-orange-600"><TrendingDown class="h-5 w-5" /></div><div><div class="text-2xl font-bold">{{ fmt(stats.used_month) }}</div><div class="text-sm text-slate-500">points utilisés ce mois</div></div></div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <div class="card overflow-hidden">
                <div class="border-b border-slate-100 p-4">
                    <div class="relative">
                        <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input v-model="search" type="search" class="input pl-9" placeholder="Rechercher un client…" aria-label="Rechercher" />
                    </div>
                </div>
                <table class="min-w-full text-sm">
                    <thead class="table-head"><tr><th class="px-6 py-3">Client</th><th class="px-6 py-3 text-right">Solde</th><th class="px-6 py-3 text-right">Valeur</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="c in customers.data" :key="c.id" class="hover:bg-slate-50/70">
                            <td class="px-6 py-3"><Link :href="route('customers.show', c.id)" class="font-medium text-slate-900 hover:text-brand-700">{{ c.display_name }}</Link><div class="text-xs text-slate-500">{{ [c.phone, c.email].filter(Boolean).join(' · ') }}</div></td>
                            <td class="px-6 py-3 text-right font-semibold tabular-nums" :class="c.balance < 0 ? 'text-red-600' : ''">{{ fmt(c.balance) }}</td>
                            <td class="px-6 py-3 text-right text-slate-600 tabular-nums">{{ money(c.balance * settings.point_value) }}</td>
                        </tr>
                    </tbody>
                </table>
                <EmptyState v-if="!customers.data.length" :icon="Coins" title="Aucun solde de points" text="Vendez un pack depuis la fiche d'un client ou en caisse : les points sont crédités à l'émission de la facture." />
            </div>
            <Pagination :links="customers.links" />
        </div>
        <aside class="space-y-6">
            <div class="card p-5 text-sm">
                <h2 class="card-title mb-3 flex items-center gap-2"><Gift class="h-4 w-4 text-slate-400" /> Packs en vente</h2>
                <ul v-if="packs.length" class="divide-y divide-slate-100">
                    <li v-for="p in packs" :key="p.id" class="flex justify-between py-2"><span>{{ p.name }}</span><span class="tabular-nums text-slate-600">{{ fmt(p.points) }} pts · {{ money(p.price) }}</span></li>
                </ul>
                <p v-else class="text-slate-500">Créez un article du catalogue avec « Points crédités à la vente » pour vendre des packs.</p>
                <Link v-if="can('products.view')" :href="route('products.index')" class="link mt-3 inline-block">Gérer dans le catalogue</Link>
            </div>
            <div class="card p-5 text-sm">
                <h2 class="card-title mb-3">Derniers mouvements</h2>
                <ul class="divide-y divide-slate-100">
                    <li v-for="t in transactions" :key="t.id" class="flex justify-between gap-2 py-2">
                        <div class="min-w-0"><Link :href="route('customers.show', t.customer.id)" class="font-medium text-slate-800 hover:text-brand-700">{{ t.customer.name }}</Link><div class="truncate text-xs text-slate-500">{{ t.label }} · {{ formatDateTime(t.created_at) }}</div></div>
                        <span class="font-semibold tabular-nums" :class="t.points > 0 ? 'text-emerald-700' : 'text-red-600'">{{ t.points > 0 ? '+' : '' }}{{ fmt(t.points) }}</span>
                    </li>
                    <li v-if="!transactions.length" class="py-4 text-center text-slate-500">Aucun mouvement.</li>
                </ul>
            </div>
        </aside>
    </div>

    <Modal :show="editing" title="Réglages des points" @close="editing = false">
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="pv">Valeur d'un point (€)</label><input id="pv" v-model="form.point_value" inputmode="decimal" class="input" /><p v-if="form.errors.point_value" class="mt-1 text-sm text-red-600">{{ form.errors.point_value }}</p></div>
            <div><label class="label" for="pe">Expiration (mois)</label><input id="pe" v-model="form.expiry_months" inputmode="numeric" class="input" placeholder="Jamais" /><p class="mt-1 text-xs text-slate-500">Les points les plus anciens expirent en premier.</p></div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="editing = false">Annuler</button><button type="button" class="btn-primary" :disabled="form.processing" @click="save">Enregistrer</button></div>
    </Modal>
</template>
