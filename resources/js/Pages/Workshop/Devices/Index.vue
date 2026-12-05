<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ScanBarcode, Search, ShieldCheck, Smartphone } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Badge from '../../../Components/Badge.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import { date } from '../../../Composables/format';

const props = defineProps({ devices: { type: Array, default: null }, filters: Object });
const search = ref(props.filters.search ?? '');
const submit = () => router.get(route('devices.index'), { search: search.value || undefined }, { preserveState: true });
</script>

<template>
    <Head title="Appareils" />
    <PageHeader title="Appareils" subtitle="Retrouvez l'historique complet d'un appareil par son numéro de série ou son IMEI." :icon="Smartphone" />
    <form class="card mb-6 flex flex-col gap-3 p-4 sm:flex-row" @submit.prevent="submit">
        <div class="relative flex-1">
            <ScanBarcode class="pointer-events-none absolute top-1/2 left-3 h-5 w-5 -translate-y-1/2 text-slate-400" />
            <input v-model="search" type="search" class="input py-3 pl-10 text-base" placeholder="Numéro de série, IMEI, marque ou modèle…" autofocus aria-label="Rechercher un appareil" />
        </div>
        <button type="submit" class="btn-primary"><Search class="h-4 w-4" /> Rechercher</button>
    </form>

    <div v-if="devices" class="card overflow-hidden">
        <ul v-if="devices.length" class="divide-y divide-slate-100">
            <li v-for="d in devices" :key="d.id">
                <Link :href="route('devices.show', d.id)" class="flex flex-col gap-2 px-6 py-4 transition hover:bg-slate-50/70 sm:flex-row sm:items-center sm:gap-4">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-500"><Smartphone class="h-5 w-5" /></div>
                    <div class="min-w-0 flex-1">
                        <div class="font-medium text-slate-900">{{ d.label }} <span class="font-normal text-slate-500">· {{ d.customer.display_name }}</span></div>
                        <div class="font-mono text-xs text-slate-500"><span v-if="d.serial_number">S/N {{ d.serial_number }}</span><span v-if="d.imei"> · IMEI {{ d.imei }}</span></div>
                    </div>
                    <Badge v-if="d.warranty" color="emerald"><ShieldCheck class="h-3 w-3" /> Garantie jusqu'au {{ date(d.warranty.until) }}</Badge>
                    <span class="text-xs text-slate-400">{{ d.tickets_count }} réparation(s)</span>
                </Link>
            </li>
        </ul>
        <EmptyState v-else :icon="Search" title="Aucun appareil trouvé" text="Vérifiez le numéro saisi." />
    </div>
    <div v-else class="card"><EmptyState :icon="ScanBarcode" title="Scannez ou saisissez un numéro" text="Un lecteur de code-barres USB fonctionne directement dans le champ de recherche." /></div>
</template>
