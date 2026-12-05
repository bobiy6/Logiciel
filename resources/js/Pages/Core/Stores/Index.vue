<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { Archive, Mail, MapPin, Pencil, Phone, Plus, Store } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import StatusBadge from '../../../Components/StatusBadge.vue';
import Badge from '../../../Components/Badge.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { useAuth } from '../../../Composables/useAuth';

defineProps({ stores: { type: Array, required: true } });
const { can } = useAuth();
const countries = { BE: ['🇧🇪', 'Belgique'], FR: ['🇫🇷', 'France'] };

function archive(store) {
    if (confirm(`Archiver le magasin « ${store.name} » ? Ses documents restent conservés.`)) {
        router.delete(route('stores.destroy', store.id));
    }
}
</script>

<template>
    <Head title="Magasins" />
    <PageHeader title="Magasins" subtitle="Le pays d'un magasin détermine les règles légales et comptables appliquées." :icon="Store">
        <Link v-if="can('stores.create')" :href="route('stores.create')" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau magasin</Link>
    </PageHeader>

    <div v-if="stores.length" class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <article v-for="s in stores" :key="s.id" class="card flex flex-col" :class="{ 'opacity-60': s.deleted_at }">
            <div class="flex items-start gap-4 p-6">
                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-50 to-brand-100 font-mono text-sm font-bold text-brand-700 ring-1 ring-brand-200">{{ s.code }}</div>
                <div class="min-w-0 flex-1">
                    <h2 class="truncate font-semibold text-slate-900">{{ s.name }}</h2>
                    <div class="mt-1 flex flex-wrap items-center gap-2">
                        <Badge>{{ countries[s.country_code]?.[0] }} {{ countries[s.country_code]?.[1] ?? s.country_code }}</Badge>
                        <StatusBadge :active="s.is_active && !s.deleted_at" :off="s.deleted_at ? 'Archivé' : 'Inactif'" />
                    </div>
                </div>
            </div>
            <dl class="flex-1 space-y-2.5 border-t border-slate-100 px-6 py-4 text-sm">
                <div class="flex items-center gap-2.5 text-slate-600"><MapPin class="h-4 w-4 shrink-0 text-slate-400" /><span class="truncate">{{ [s.street, [s.postal_code, s.city].filter(Boolean).join(' ')].filter(Boolean).join(', ') || '—' }}</span></div>
                <div v-if="s.email" class="flex items-center gap-2.5 text-slate-600"><Mail class="h-4 w-4 shrink-0 text-slate-400" /><span class="truncate">{{ s.email }}</span></div>
                <div v-if="s.phone" class="flex items-center gap-2.5 text-slate-600"><Phone class="h-4 w-4 shrink-0 text-slate-400" />{{ s.phone }}</div>
                <div class="flex items-center gap-2.5 text-slate-600"><span class="w-4 text-center text-[10px] font-bold text-slate-400">TVA</span><span class="font-mono text-xs">{{ s.vat_number ?? '—' }}</span></div>
            </dl>
            <div v-if="!s.deleted_at && (can('stores.update') || can('stores.delete'))" class="flex justify-end gap-1 border-t border-slate-100 px-4 py-3">
                <button v-if="can('stores.delete')" type="button" class="btn text-slate-600 hover:bg-red-50 hover:text-red-600" @click="archive(s)"><Archive class="h-4 w-4" /> Archiver</button>
                <Link v-if="can('stores.update')" :href="route('stores.edit', s.id)" class="btn text-brand-700 hover:bg-brand-50"><Pencil class="h-4 w-4" /> Modifier</Link>
            </div>
        </article>
    </div>
    <div v-else class="card"><EmptyState :icon="Store" title="Aucun magasin" text="Créez votre premier magasin pour commencer." /></div>
</template>
