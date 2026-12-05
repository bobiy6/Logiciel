<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Ban, Clock, Copy, FileDown, FileSignature, Mail, Pencil, Plus, Receipt, RefreshCw, Trash2 } from '@lucide/vue';
import PageHeader from '../../Components/PageHeader.vue';
import Modal from '../../Components/Modal.vue';
import Badge from '../../Components/Badge.vue';
import { useAuth } from '../../Composables/useAuth';
import { date, money } from '../../Composables/format';
import { contractStatusColors, hours } from '../../Composables/contracts';

const props = defineProps({ contract: Object, usages: Array, tickets: Array, types: Object });
const { can } = useAuth();
const c = props.contract;
const usageModal = ref(false);
const usage = useForm({ hours: '', minutes: '', description: '', used_on: new Date().toISOString().slice(0, 10) });
const addUsage = () => usage.post(route('contracts.usages.store', c.id), { preserveScroll: true, onSuccess: () => { usageModal.value = false; usage.reset(); } });
const cancelModal = ref(false);
const cancelForm = useForm({ reason: '' });
const cancel = () => cancelForm.post(route('contracts.cancel', c.id), { preserveScroll: true, onSuccess: () => (cancelModal.value = false) });
const post = (name, msg) => (!msg || confirm(msg)) && router.post(route(name, c.id), {}, { preserveScroll: true });
const removeUsage = (u) => confirm('Retirer cette intervention du décompte ?') && router.delete(route('contracts.usages.destroy', [c.id, u.id]), { preserveScroll: true });
const copied = ref(false);
const copy = async () => { await navigator.clipboard.writeText(c.portal_url); copied.value = true; setTimeout(() => (copied.value = false), 1500); };
const pct = () => Math.min(100, (c.used_minutes / Math.max(1, c.included_minutes)) * 100);
</script>

<template>
    <Head :title="`Contrat ${c.number}`" />
    <Link :href="route('contracts.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Contrats</Link>
    <PageHeader :title="c.title" :subtitle="`${c.number} · ${c.type_label} · ${c.customer.name}`" :icon="FileSignature">
        <a :href="route('contracts.pdf', c.id)" target="_blank" class="btn-secondary"><FileDown class="h-4 w-4" /> PDF</a>
        <button v-if="c.customer.email" type="button" class="btn-secondary" @click="post('contracts.send', 'Envoyer le contrat par e-mail au client ?')"><Mail class="h-4 w-4" /> Envoyer</button>
        <Link v-if="c.status === 'active' && can('contracts.update')" :href="route('contracts.edit', c.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Modifier</Link>
        <button v-if="c.price && !c.invoice && can('invoices.create')" type="button" class="btn-primary" @click="post('contracts.invoice')"><Receipt class="h-4 w-4" /> Facturer la période</button>
    </PageHeader>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card p-6">
                <div class="grid gap-6 sm:grid-cols-3">
                    <div><div class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Période</div><div class="mt-1 font-semibold">{{ date(c.starts_on) }} → {{ date(c.ends_on) }}</div><div class="text-sm" :class="c.expiring ? 'font-medium text-amber-700' : 'text-slate-500'">{{ c.status === 'active' ? (c.days_left >= 0 ? `${c.days_left} jour(s) restant(s)` : 'échu') : c.status_label }}</div></div>
                    <div><div class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Prix</div><div class="mt-1 font-semibold">{{ c.price ? money(c.price) + ' TVAC' : 'Gratuit / inclus' }}</div><div class="text-sm text-slate-500">pour {{ c.duration_months }} mois</div></div>
                    <div><div class="text-xs font-semibold tracking-wide text-slate-500 uppercase">Reconduction</div><div class="mt-1 font-semibold">{{ c.auto_renew ? 'Automatique' : 'Sur demande' }}</div><div class="text-sm text-slate-500">alerte {{ c.notice_days }} j avant<span v-if="c.expiry_alert_sent_at"> · envoyée</span></div></div>
                </div>
                <div v-if="c.included_minutes !== null" class="mt-6">
                    <div class="mb-1 flex justify-between text-sm"><span class="font-medium">Heures utilisées : {{ hours(c.used_minutes) }} sur {{ hours(c.included_minutes) }}</span><span :class="c.remaining_minutes < 0 ? 'font-semibold text-red-600' : 'text-slate-500'">{{ c.remaining_minutes < 0 ? `Dépassement de ${hours(-c.remaining_minutes)}` : `Reste ${hours(c.remaining_minutes)}` }}</span></div>
                    <div class="h-2.5 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full" :class="c.remaining_minutes < 0 ? 'bg-red-500' : pct() > 80 ? 'bg-amber-500' : 'bg-brand-500'" :style="{ width: pct() + '%' }" /></div>
                </div>
            </section>

            <section class="card overflow-hidden">
                <div class="card-header"><h2 class="card-title flex items-center gap-2"><Clock class="h-4 w-4 text-slate-400" /> Interventions</h2><button v-if="c.status === 'active' && can('contracts.update')" type="button" class="btn-secondary" @click="usageModal = true"><Plus class="h-4 w-4" /> Imputer du temps</button></div>
                <table class="min-w-full text-sm">
                    <thead class="table-head"><tr><th class="px-6 py-2">Date</th><th class="px-6 py-2">Intervention</th><th class="px-6 py-2 text-right">Durée</th><th class="w-10"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="u in usages" :key="u.id">
                            <td class="px-6 py-2 whitespace-nowrap">{{ date(u.used_on) }}</td>
                            <td class="px-6 py-2">{{ u.description }}<div class="text-xs text-slate-500"><Link v-if="u.ticket" :href="route('tickets.show', u.ticket.id)" class="link">{{ u.ticket.number }}</Link><span v-if="u.user"> · {{ u.user }}</span></div></td>
                            <td class="px-6 py-2 text-right font-medium tabular-nums">{{ hours(u.minutes) }}</td>
                            <td class="px-2"><button v-if="can('contracts.update')" type="button" class="btn-icon hover:text-red-600" aria-label="Retirer" @click="removeUsage(u)"><Trash2 class="h-4 w-4" /></button></td>
                        </tr>
                        <tr v-if="!usages.length"><td colspan="4" class="px-6 py-8 text-center text-slate-500">Aucune intervention. Rattachez un ticket à ce contrat : son temps sera décompté à la clôture.</td></tr>
                    </tbody>
                </table>
            </section>

            <section v-if="c.description" class="card p-6"><h2 class="card-title mb-2">Prestations couvertes</h2><p class="text-sm whitespace-pre-line text-slate-700">{{ c.description }}</p></section>
        </div>

        <aside class="space-y-6">
            <section class="card space-y-3 p-5 text-sm">
                <div class="flex items-center justify-between"><span class="text-slate-500">Statut</span><Badge :color="c.expiring ? 'amber' : contractStatusColors[c.status]">{{ c.expiring ? 'Expire bientôt' : c.status_label }}</Badge></div>
                <div class="flex justify-between"><span class="text-slate-500">Client</span><Link :href="route('customers.show', c.customer.id)" class="link">{{ c.customer.name }}</Link></div>
                <div class="flex justify-between"><span class="text-slate-500">Facture</span><Link v-if="c.invoice" :href="route('invoices.show', c.invoice.id)" class="link">{{ c.invoice.label }}</Link><span v-else class="text-slate-400">—</span></div>
                <div v-if="c.renewed_from" class="flex justify-between"><span class="text-slate-500">Renouvelle</span><Link :href="route('contracts.show', c.renewed_from.id)" class="link">{{ c.renewed_from.number }}</Link></div>
                <div v-if="c.renewed_to" class="flex justify-between"><span class="text-slate-500">Renouvelé par</span><Link :href="route('contracts.show', c.renewed_to.id)" class="link">{{ c.renewed_to.number }}</Link></div>
                <div v-if="c.cancel_reason" class="rounded-lg bg-red-50 p-3 text-red-800">Résilié le {{ date(c.cancelled_at) }} : {{ c.cancel_reason }}</div>
                <div class="text-xs text-slate-400">Créé par {{ c.creator ?? '—' }}</div>
            </section>
            <section v-if="c.internal_notes" class="card border-amber-200 bg-amber-50/40 p-5 text-sm"><div class="mb-1 text-xs font-semibold tracking-wide text-amber-800 uppercase">Notes internes</div><p class="whitespace-pre-line">{{ c.internal_notes }}</p></section>
            <section v-if="tickets.length" class="card p-5 text-sm">
                <h2 class="card-title mb-2">Tickets rattachés</h2>
                <ul class="divide-y divide-slate-100"><li v-for="t in tickets" :key="t.id" class="py-2"><Link :href="route('tickets.show', t.id)" class="font-medium hover:text-brand-700">{{ t.number }}</Link> <span class="text-slate-500">· {{ t.status }}</span><div class="truncate text-xs text-slate-500">{{ t.problem }}</div></li></ul>
            </section>
            <section v-if="c.portal_url" class="card p-5 text-sm"><h2 class="card-title mb-2">Lien client</h2><p class="mb-2 text-slate-500">Le client consulte son contrat et ses heures restantes en ligne.</p><button type="button" class="btn-secondary w-full justify-center" @click="copy"><Copy class="h-4 w-4" /> {{ copied ? 'Copié !' : 'Copier le lien' }}</button></section>
            <section class="card space-y-2 p-5">
                <button v-if="['active', 'expired'].includes(c.status) && can('contracts.create')" type="button" class="btn-secondary w-full justify-center" @click="post('contracts.renew', 'Créer la période suivante de ce contrat maintenant ?')"><RefreshCw class="h-4 w-4" /> Renouveler maintenant</button>
                <button v-if="c.status === 'active' && can('contracts.delete')" type="button" class="btn-secondary w-full justify-center text-red-700" @click="cancelModal = true"><Ban class="h-4 w-4" /> Résilier</button>
            </section>
        </aside>
    </div>

    <Modal :show="usageModal" title="Imputer du temps au contrat" @close="usageModal = false">
        <div class="grid gap-4 sm:grid-cols-3">
            <div><label class="label" for="u-h">Heures</label><input id="u-h" v-model="usage.hours" inputmode="numeric" class="input" /></div>
            <div><label class="label" for="u-m">Minutes</label><input id="u-m" v-model="usage.minutes" inputmode="numeric" class="input" /></div>
            <div><label class="label" for="u-d">Date</label><input id="u-d" v-model="usage.used_on" type="date" class="input" /></div>
            <div class="sm:col-span-3"><label class="label" for="u-desc">Intervention</label><input id="u-desc" v-model="usage.description" class="input" placeholder="Assistance à distance, mise à jour du serveur…" /><p v-if="usage.errors.description || usage.errors.minutes" class="mt-1 text-sm text-red-600">{{ usage.errors.description || usage.errors.minutes }}</p></div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="usageModal = false">Annuler</button><button type="button" class="btn-primary" :disabled="usage.processing" @click="addUsage">Imputer</button></div>
    </Modal>
    <Modal :show="cancelModal" title="Résilier le contrat" @close="cancelModal = false">
        <label class="label" for="c-r">Motif</label><input id="c-r" v-model="cancelForm.reason" class="input" /><p v-if="cancelForm.errors.reason" class="mt-1 text-sm text-red-600">{{ cancelForm.errors.reason }}</p>
        <p class="mt-3 text-sm text-slate-500">Le contrat ne sera plus reconduit. Les interventions et la facture restent consultables.</p>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="cancelModal = false">Annuler</button><button type="button" class="btn-primary bg-red-600 hover:bg-red-700" :disabled="cancelForm.processing" @click="cancel">Résilier</button></div>
    </Modal>
</template>
