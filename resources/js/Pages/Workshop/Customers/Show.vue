<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Building2, Mail, MapPin, Pencil, Phone, Plus, ShieldCheck, Smartphone, StickyNote, Ticket, Trash2 } from '@lucide/vue';
import Avatar from '../../../Components/Avatar.vue';
import Badge from '../../../Components/Badge.vue';
import StatusPill from '../../../Components/StatusPill.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import Modal from '../../../Components/Modal.vue';
import DeviceFields from '../../../Components/DeviceFields.vue';
import SalesDocumentsCard from '../../../Components/SalesDocumentsCard.vue';
import PointsCard from '../../../Components/PointsCard.vue';
import ContractsCard from '../../../Components/ContractsCard.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date } from '../../../Composables/format';

const props = defineProps({ customer: Object, devices: Array, tickets: Array, deviceTypes: Object, documents: { type: Object, default: null }, points: { type: Object, default: null }, contracts: { type: Object, default: null } });
const { can } = useAuth();
const adding = ref(false);
const deviceForm = useForm({ type: 'smartphone', brand: '', model: '', serial_number: '', imei: '', color: '' });
const addDevice = () => deviceForm.post(route('devices.store', props.customer.id), { preserveScroll: true, onSuccess: () => { adding.value = false; deviceForm.reset(); } });
const remove = () => window.confirm('Supprimer ce client ? Son historique reste conservé.') && router.delete(route('customers.destroy', props.customer.id));
</script>

<template>
    <Head :title="customer.display_name" />
    <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-4">
            <Avatar :name="customer.display_name" size="lg" />
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">{{ customer.display_name }}</h1>
                <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                    <Badge v-if="customer.type === 'company'" color="sky"><Building2 class="h-3 w-3" /> Entreprise</Badge>
                    <span>Client depuis le {{ date(customer.created_at) }}</span>
                </div>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button v-if="can('customers.delete')" type="button" class="btn-secondary" @click="remove"><Trash2 class="h-4 w-4" /></button>
            <Link v-if="can('customers.update')" :href="route('customers.edit', customer.id)" class="btn-secondary"><Pencil class="h-4 w-4" /> Modifier</Link>
            <Link v-if="can('tickets.create')" :href="route('tickets.create', { customer: customer.id })" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau ticket</Link>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <section class="card p-6">
                <h2 class="card-title mb-4">Coordonnées</h2>
                <dl class="space-y-3 text-sm">
                    <div v-if="customer.phone" class="flex items-center gap-3"><Phone class="h-4 w-4 text-slate-400" /><a :href="`tel:${customer.phone}`" class="link">{{ customer.phone }}</a></div>
                    <div v-if="customer.mobile" class="flex items-center gap-3"><Smartphone class="h-4 w-4 text-slate-400" /><a :href="`tel:${customer.mobile}`" class="link">{{ customer.mobile }}</a></div>
                    <div v-if="customer.email" class="flex items-center gap-3"><Mail class="h-4 w-4 text-slate-400" /><a :href="`mailto:${customer.email}`" class="link truncate">{{ customer.email }}</a></div>
                    <div v-if="customer.street || customer.city" class="flex items-start gap-3"><MapPin class="mt-0.5 h-4 w-4 text-slate-400" /><span class="text-slate-700">{{ customer.street }}<br />{{ customer.postal_code }} {{ customer.city }}</span></div>
                    <div v-if="customer.vat_number" class="flex items-center gap-3"><span class="w-4 text-[10px] font-bold text-slate-400">TVA</span><span class="font-mono text-xs">{{ customer.vat_number }}</span></div>
                </dl>
                <div class="mt-5 flex flex-wrap gap-1.5 border-t border-slate-100 pt-4">
                    <Badge :color="customer.accepts_email ? 'emerald' : 'slate'">E-mails {{ customer.accepts_email ? 'acceptés' : 'refusés' }}</Badge>
                    <Badge :color="customer.accepts_sms ? 'emerald' : 'slate'">SMS {{ customer.accepts_sms ? 'acceptés' : 'refusés' }}</Badge>
                    <Badge :color="customer.accepts_marketing ? 'emerald' : 'slate'">Offres {{ customer.accepts_marketing ? 'acceptées' : 'refusées' }}</Badge>
                </div>
            </section>
            <section v-if="customer.notes" class="card border-l-4 border-amber-400 p-6">
                <h2 class="mb-2 flex items-center gap-2 text-sm font-semibold text-amber-800"><StickyNote class="h-4 w-4" /> Note interne</h2>
                <p class="text-sm whitespace-pre-line text-slate-700">{{ customer.notes }}</p>
            </section>
            <ContractsCard v-if="contracts" :contracts="contracts" :customer-id="customer.id" />
            <PointsCard v-if="points" :points="points" :customer-id="customer.id" />
            <SalesDocumentsCard v-if="documents" :documents="documents" :customer-id="customer.id" />
        </div>

        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Appareils <span class="ml-1 text-sm font-normal text-slate-400">{{ devices.length }}</span></h2>
                    <button v-if="can('devices.create')" type="button" class="btn-secondary" @click="adding = true"><Plus class="h-4 w-4" /> Ajouter</button>
                </div>
                <ul v-if="devices.length" class="divide-y divide-slate-100">
                    <li v-for="d in devices" :key="d.id">
                        <Link :href="route('devices.show', d.id)" class="flex items-center gap-4 px-6 py-4 transition hover:bg-slate-50/70">
                            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-slate-100 text-slate-500"><Smartphone class="h-5 w-5" /></div>
                            <div class="min-w-0 flex-1">
                                <div class="font-medium text-slate-900">{{ d.label }}</div>
                                <div class="text-xs text-slate-500">{{ d.type_label }}<span v-if="d.serial_number"> · S/N {{ d.serial_number }}</span><span v-if="d.imei"> · IMEI {{ d.imei }}</span></div>
                            </div>
                            <Badge v-if="d.warranty" color="emerald"><ShieldCheck class="h-3 w-3" /> Garantie jusqu'au {{ date(d.warranty.until) }}</Badge>
                            <span class="text-xs text-slate-400">{{ d.tickets_count }} réparation(s)</span>
                        </Link>
                    </li>
                </ul>
                <EmptyState v-else :icon="Smartphone" title="Aucun appareil" text="Les appareils sont ajoutés automatiquement lors de la création d'un ticket." />
            </section>

            <section class="card overflow-hidden">
                <div class="card-header"><h2 class="card-title">Réparations</h2></div>
                <ul v-if="tickets.length" class="divide-y divide-slate-100">
                    <li v-for="t in tickets" :key="t.id">
                        <Link :href="route('tickets.show', t.id)" class="flex flex-col gap-1 px-6 py-4 transition hover:bg-slate-50/70 sm:flex-row sm:items-center sm:gap-4">
                            <span class="font-mono text-sm font-semibold text-brand-700">{{ t.number }}</span>
                            <span class="min-w-0 flex-1 truncate text-sm text-slate-600">{{ t.device?.brand }} {{ t.device?.model }} — {{ t.problem }}</span>
                            <Badge v-if="t.is_warranty" color="emerald">Garantie</Badge>
                            <StatusPill :status="t.status" />
                            <span class="text-xs whitespace-nowrap text-slate-400">{{ date(t.created_at) }}</span>
                        </Link>
                    </li>
                </ul>
                <EmptyState v-else :icon="Ticket" title="Aucune réparation" />
            </section>
        </div>
    </div>

    <Modal :show="adding" title="Ajouter un appareil" @close="adding = false">
        <DeviceFields v-model="deviceForm" :types="deviceTypes" :errors="deviceForm.errors" />
        <template #footer>
            <button type="button" class="btn-secondary" @click="adding = false">Annuler</button>
            <button type="button" class="btn-primary" :disabled="deviceForm.processing" @click="addDevice">Ajouter</button>
        </template>
    </Modal>
</template>
