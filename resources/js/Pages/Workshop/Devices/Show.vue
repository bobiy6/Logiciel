<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, ShieldCheck, Smartphone, Trash2 } from '@lucide/vue';
import Badge from '../../../Components/Badge.vue';
import StatusPill from '../../../Components/StatusPill.vue';
import EmptyState from '../../../Components/EmptyState.vue';
import Modal from '../../../Components/Modal.vue';
import DeviceFields from '../../../Components/DeviceFields.vue';
import { useAuth } from '../../../Composables/useAuth';
import { date } from '../../../Composables/format';

const props = defineProps({ device: Object, tickets: Array, deviceTypes: Object });
const { can } = useAuth();
const editing = ref(false);
const form = useForm({ type: props.device.type, brand: props.device.brand ?? '', model: props.device.model ?? '', serial_number: props.device.serial_number ?? '', imei: props.device.imei ?? '', color: props.device.color ?? '' });
const remove = () => window.confirm('Supprimer cet appareil ?') && router.delete(route('devices.destroy', props.device.id));
const save = () => form.put(route('devices.update', props.device.id), { preserveScroll: true, onSuccess: () => (editing.value = false) });
</script>

<template>
    <Head :title="device.label" />
    <div class="mb-8 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-4">
            <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-white text-brand-600 shadow-sm ring-1 ring-slate-200"><Smartphone class="h-7 w-7" /></div>
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">{{ device.label }}</h1>
                <p class="text-sm text-slate-500">{{ device.type_label }} · <Link :href="route('customers.show', device.customer.id)" class="link">{{ device.customer.display_name }}</Link></p>
            </div>
        </div>
        <div class="flex gap-2">
            <button v-if="can('devices.delete') && !tickets.length" type="button" class="btn-secondary" @click="remove"><Trash2 class="h-4 w-4" /></button>
            <button v-if="can('devices.update')" type="button" class="btn-secondary" @click="editing = true"><Pencil class="h-4 w-4" /> Modifier</button>
            <Link v-if="can('tickets.create')" :href="route('tickets.create', { customer: device.customer.id, device: device.id })" class="btn-primary"><Plus class="h-4 w-4" /> Nouveau ticket</Link>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-6">
            <dl class="space-y-4 text-sm">
                <div><dt class="text-slate-500">Numéro de série</dt><dd class="font-mono font-medium text-slate-900">{{ device.serial_number || '—' }}</dd></div>
                <div v-if="device.imei"><dt class="text-slate-500">IMEI</dt><dd class="font-mono font-medium text-slate-900">{{ device.imei }}</dd></div>
                <div v-if="device.color"><dt class="text-slate-500">Couleur</dt><dd class="font-medium text-slate-900">{{ device.color }}</dd></div>
            </dl>
            <div v-if="device.warranty" class="mt-5 flex items-start gap-3 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800 ring-1 ring-emerald-600/20">
                <ShieldCheck class="h-5 w-5 shrink-0 text-emerald-500" />
                <span>Sous garantie jusqu'au <strong>{{ date(device.warranty.until) }}</strong> (réparation {{ device.warranty.ticket }}).</span>
            </div>
        </section>
        <section class="card overflow-hidden lg:col-span-2">
            <div class="card-header"><h2 class="card-title">Historique des réparations</h2></div>
            <ol v-if="tickets.length" class="relative space-y-0 p-6">
                <li v-for="(t, i) in tickets" :key="t.id" class="relative pb-6 pl-8 last:pb-0">
                    <span v-if="i < tickets.length - 1" class="absolute top-3 left-[7px] h-full w-px bg-slate-200" />
                    <span class="absolute top-1.5 left-0 h-[15px] w-[15px] rounded-full border-2 border-white bg-brand-500 ring-1 ring-brand-200" />
                    <Link :href="route('tickets.show', t.id)" class="block rounded-xl p-3 -m-3 transition hover:bg-slate-50">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-sm font-semibold text-brand-700">{{ t.number }}</span>
                            <StatusPill :status="t.status" />
                            <Badge v-if="t.is_warranty" color="emerald">Retour garantie</Badge>
                            <span class="ml-auto text-xs text-slate-400">{{ date(t.created_at) }}</span>
                        </div>
                        <p class="mt-1 text-sm text-slate-700">{{ t.problem }}</p>
                        <p v-if="t.diagnosis" class="mt-1 text-sm text-slate-500"><strong class="font-medium">Diagnostic :</strong> {{ t.diagnosis }}</p>
                        <p v-if="t.assignee" class="mt-1 text-xs text-slate-400">Technicien : {{ t.assignee.name }}</p>
                    </Link>
                </li>
            </ol>
            <EmptyState v-else title="Aucune réparation pour cet appareil" />
        </section>
    </div>

    <Modal :show="editing" title="Modifier l'appareil" @close="editing = false">
        <DeviceFields v-model="form" :types="deviceTypes" :errors="form.errors" />
        <template #footer>
            <button type="button" class="btn-secondary" @click="editing = false">Annuler</button>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save">Enregistrer</button>
        </template>
    </Modal>
</template>
