<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { AlertCircle, CheckCircle2, CopyX, FileSpreadsheet, Upload } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Badge from '../../../Components/Badge.vue';

const props = defineProps({ preview: { type: Object, default: null }, columns: { type: Object, required: true } });
const upload = useForm({ file: null });
const confirm = useForm({ token: props.preview?.token ?? '' });
const labels = { first_name: 'Prénom', last_name: 'Nom', company_name: 'Société', vat_number: 'TVA', email: 'E-mail', phone: 'Téléphone', mobile: 'GSM', street: 'Adresse', postal_code: 'Code postal', city: 'Ville', country_code: 'Pays', notes: 'Notes' };
const statusStyle = { new: ['emerald', 'Nouveau'], duplicate: ['amber', 'Doublon'], error: ['red', 'Erreur'] };
</script>

<template>
    <Head title="Importer des clients" />
    <PageHeader title="Importer des clients" subtitle="Depuis votre ancien logiciel ou un tableau Excel enregistré en CSV." :icon="Upload" />

    <div v-if="!preview" class="grid gap-6 lg:grid-cols-3">
        <form class="card p-6 lg:col-span-2" @submit.prevent="upload.post(route('customers.import.preview'))">
            <label class="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-300 px-6 py-14 text-center transition hover:border-brand-400 hover:bg-brand-50/30">
                <FileSpreadsheet class="h-10 w-10 text-brand-500" />
                <span class="mt-3 font-semibold text-slate-900">{{ upload.file ? upload.file.name : 'Choisir un fichier CSV' }}</span>
                <span class="mt-1 text-sm text-slate-500">Séparateur ; ou , — encodage UTF-8 ou Windows (Excel)</span>
                <input type="file" accept=".csv,text/csv" class="sr-only" @change="upload.file = $event.target.files[0]" />
            </label>
            <p v-if="upload.errors.file" class="mt-3 text-sm text-red-600">{{ upload.errors.file }}</p>
            <div class="mt-6 flex justify-end gap-2">
                <Link :href="route('customers.index')" class="btn-secondary">Annuler</Link>
                <button type="submit" class="btn-primary" :disabled="!upload.file || upload.processing">Analyser le fichier</button>
            </div>
        </form>
        <aside class="card p-6 text-sm">
            <h2 class="card-title mb-3">Colonnes reconnues</h2>
            <p class="mb-4 text-slate-500">La première ligne doit contenir les titres. Rien n'est enregistré avant votre confirmation.</p>
            <ul class="space-y-2">
                <li v-for="(aliases, key) in columns" :key="key" class="flex justify-between gap-3"><span class="font-medium text-slate-800">{{ labels[key] }}</span><span class="truncate text-right text-xs text-slate-400">{{ aliases.slice(0, 3).join(', ') }}</span></li>
            </ul>
            <p class="mt-4 text-xs text-slate-500">Un client avec le même e-mail ou le même téléphone qu'un client existant est ignoré (doublon).</p>
        </aside>
    </div>

    <template v-else>
        <div class="mb-6 grid gap-4 sm:grid-cols-3">
            <div class="card flex items-center gap-4 p-5"><CheckCircle2 class="h-8 w-8 text-emerald-500" /><div><div class="text-2xl font-bold">{{ preview.counts.new }}</div><div class="text-sm text-slate-500">nouveaux clients</div></div></div>
            <div class="card flex items-center gap-4 p-5"><CopyX class="h-8 w-8 text-amber-500" /><div><div class="text-2xl font-bold">{{ preview.counts.duplicate }}</div><div class="text-sm text-slate-500">doublons ignorés</div></div></div>
            <div class="card flex items-center gap-4 p-5"><AlertCircle class="h-8 w-8 text-red-500" /><div><div class="text-2xl font-bold">{{ preview.counts.error }}</div><div class="text-sm text-slate-500">lignes en erreur</div></div></div>
        </div>
        <div class="card overflow-hidden">
            <div class="card-header">
                <h2 class="card-title">Aperçu — {{ preview.file }}</h2>
                <span class="text-xs text-slate-500">{{ Object.keys(preview.columns).length }} colonne(s) reconnue(s)<span v-if="preview.total > preview.rows.length"> · 200 premières lignes sur {{ preview.total }}</span></span>
            </div>
            <div class="max-h-[28rem] overflow-auto">
                <table class="min-w-full text-sm">
                    <thead class="table-head sticky top-0"><tr><th class="px-4 py-2">Ligne</th><th class="px-4 py-2">Résultat</th><th v-for="f in Object.values(preview.columns)" :key="f" class="px-4 py-2">{{ labels[f] }}</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="r in preview.rows" :key="r.line" :class="{ 'bg-red-50/40': r.status === 'error' }">
                            <td class="px-4 py-2 text-slate-400">{{ r.line }}</td>
                            <td class="px-4 py-2 whitespace-nowrap"><Badge :color="statusStyle[r.status][0]">{{ statusStyle[r.status][1] }}</Badge> <span v-if="r.message" class="ml-1 text-xs text-slate-500">{{ r.message }}</span></td>
                            <td v-for="f in Object.values(preview.columns)" :key="f" class="px-4 py-2 whitespace-nowrap text-slate-700">{{ r.data[f] ?? '' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="mt-6 flex justify-end gap-2">
            <Link :href="route('customers.import')" class="btn-secondary">Choisir un autre fichier</Link>
            <button type="button" class="btn-primary" :disabled="!preview.counts.new || confirm.processing" @click="confirm.post(route('customers.import.store'))">Importer {{ preview.counts.new }} client(s)</button>
        </div>
    </template>
</template>
