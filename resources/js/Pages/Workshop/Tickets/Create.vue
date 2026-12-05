<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Camera, Check, Loader2, Plus, Search, ShieldCheck, Smartphone, Ticket, UserPlus, X } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import TextInput from '../../../Components/TextInput.vue';
import FormField from '../../../Components/FormField.vue';
import Avatar from '../../../Components/Avatar.vue';
import Badge from '../../../Components/Badge.vue';
import DeviceFields from '../../../Components/DeviceFields.vue';
import ChecklistEditor from '../../../Components/ChecklistEditor.vue';
import PatternLock from '../../../Components/PatternLock.vue';
import SignaturePad from '../../../Components/SignaturePad.vue';
import { useAuth } from '../../../Composables/useAuth';
import { api } from '../../../Composables/api';
import { date } from '../../../Composables/format';

const props = defineProps({
    preselected: Object, deviceTypes: Object, checklists: Object, checklistStates: Object, unlockTypes: Object,
    priorities: Object, technicians: Array, defaultDueDate: String, intakeTerms: String, problem: { type: String, default: "" },
});
const { can } = useAuth();

// --- Client ---
const customer = ref(props.preselected);
const query = ref('');
const results = ref([]);
const searching = ref(false);
const newCustomer = ref(false);
const customerForm = reactive({ type: 'individual', first_name: '', last_name: '', company_name: '', email: '', phone: '', accepts_email: true });
const customerErrors = ref({});
let timer;
watch(query, (q) => {
    clearTimeout(timer);
    if (q.trim().length < 2) { results.value = []; return; }
    timer = setTimeout(async () => {
        searching.value = true;
        try { results.value = await api(route('customers.lookup', { q })); } finally { searching.value = false; }
    }, 250);
});
async function createCustomer() {
    customerErrors.value = {};
    try {
        customer.value = await api(route('customers.store'), { method: 'POST', body: customerForm });
        newCustomer.value = false;
        newDevice.value = true;
    } catch (e) { customerErrors.value = e.errors ?? {}; }
}
function pickCustomer(c) {
    customer.value = c;
    query.value = '';
    results.value = [];
    newDevice.value = c.devices.length === 0;
}

// --- Appareil ---
const deviceId = ref(props.preselected?.device_id ?? null);
const newDevice = ref(props.preselected ? props.preselected.devices.length === 0 : false);
const deviceForm = reactive({ type: 'smartphone', brand: '', model: '', serial_number: '', imei: '', color: '' });
const deviceErrors = ref({});
const device = computed(() => customer.value?.devices.find((d) => d.id === deviceId.value));
async function createDevice() {
    deviceErrors.value = {};
    try {
        const d = await api(route('devices.store', customer.value.id), { method: 'POST', body: deviceForm });
        customer.value.devices.unshift(d);
        deviceId.value = d.id;
        newDevice.value = false;
    } catch (e) { deviceErrors.value = e.errors ?? {}; }
}

// --- Ticket ---
const form = useForm({
    customer_id: null, device_id: null, problem: props.problem ?? '', accessories: '', checklist: [], unlock_type: 'none', unlock_code: '',
    estimated_price: '', deposit_amount: '', due_at: props.defaultDueDate, priority: 'normal', assigned_to: null, photos: [], signature: null,
});
watch(device, (d) => { if (d) form.checklist = JSON.parse(JSON.stringify(props.checklists[d.type] ?? props.checklists.other)); }, { immediate: true });
watch(() => form.unlock_type, () => (form.unlock_code = ''));

const previews = ref([]);
function addPhotos(e) {
    for (const file of e.target.files) {
        form.photos.push(file);
        previews.value.push(URL.createObjectURL(file));
    }
    e.target.value = '';
}
function removePhoto(i) {
    form.photos.splice(i, 1);
    previews.value.splice(i, 1);
}

const ready = computed(() => customer.value && device.value && form.problem.trim());
function submit() {
    form.customer_id = customer.value?.id;
    form.device_id = deviceId.value;
    form.post(route('tickets.store'), { forceFormData: true });
}
</script>

<template>
    <Head title="Nouveau ticket" />
    <PageHeader title="Nouveau ticket" subtitle="Dépôt d'un appareil en réparation." :icon="Ticket" />

    <form class="space-y-6" @submit.prevent="submit">
        <!-- 1. Client -->
        <section class="card">
            <div class="card-header">
                <h2 class="card-title flex items-center gap-3"><span class="flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold" :class="customer ? 'bg-emerald-500 text-white' : 'bg-brand-600 text-white'"><Check v-if="customer" class="h-4 w-4" /><template v-else>1</template></span>Client</h2>
                <button v-if="customer" type="button" class="link text-sm" @click="customer = null; deviceId = null">Changer</button>
            </div>
            <div class="p-6">
                <div v-if="customer" class="flex items-center gap-4">
                    <Avatar :name="customer.display_name" size="lg" />
                    <div>
                        <div class="font-semibold text-slate-900">{{ customer.display_name }}</div>
                        <div class="text-sm text-slate-500">{{ [customer.phone, customer.email].filter(Boolean).join(' · ') }}</div>
                    </div>
                </div>
                <template v-else-if="!newCustomer">
                    <div class="relative">
                        <Search class="pointer-events-none absolute top-1/2 left-3 h-5 w-5 -translate-y-1/2 text-slate-400" />
                        <input v-model="query" type="search" class="input py-3 pl-10 text-base" placeholder="Rechercher par nom, téléphone ou e-mail…" autofocus aria-label="Rechercher un client" />
                        <Loader2 v-if="searching" class="absolute top-1/2 right-3 h-5 w-5 -translate-y-1/2 animate-spin text-slate-400" />
                    </div>
                    <ul v-if="results.length" class="mt-3 divide-y divide-slate-100 rounded-xl ring-1 ring-slate-200">
                        <li v-for="c in results" :key="c.id">
                            <button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-left transition hover:bg-brand-50/50" @click="pickCustomer(c)">
                                <Avatar :name="c.display_name" size="sm" />
                                <span class="flex-1"><span class="block font-medium text-slate-900">{{ c.display_name }}</span><span class="text-xs text-slate-500">{{ [c.phone, c.email].filter(Boolean).join(' · ') }}</span></span>
                                <span class="text-xs text-slate-400">{{ c.devices.length }} appareil(s)</span>
                            </button>
                        </li>
                    </ul>
                    <p v-else-if="query.length >= 2 && !searching" class="mt-3 text-sm text-slate-500">Aucun client trouvé.</p>
                    <button v-if="can('customers.create')" type="button" class="btn-secondary mt-4" @click="newCustomer = true; customerForm.last_name = query"><UserPlus class="h-4 w-4" /> Nouveau client</button>
                </template>
                <div v-else class="space-y-4">
                    <div class="inline-flex overflow-hidden rounded-lg ring-1 ring-slate-200">
                        <button v-for="(l, k) in { individual: 'Particulier', company: 'Entreprise' }" :key="k" type="button" class="px-4 py-2 text-sm font-medium" :class="customerForm.type === k ? 'bg-brand-600 text-white' : 'bg-white text-slate-600'" @click="customerForm.type = k">{{ l }}</button>
                    </div>
                    <TextInput v-if="customerForm.type === 'company'" id="c_company" v-model="customerForm.company_name" label="Société" required :error="customerErrors.company_name" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <TextInput id="c_first" v-model="customerForm.first_name" label="Prénom" :error="customerErrors.first_name" />
                        <TextInput id="c_last" v-model="customerForm.last_name" label="Nom" :required="customerForm.type === 'individual'" :error="customerErrors.last_name" />
                        <TextInput id="c_phone" v-model="customerForm.phone" label="Téléphone" type="tel" :error="customerErrors.phone" />
                        <TextInput id="c_email" v-model="customerForm.email" label="E-mail" type="email" :error="customerErrors.email" />
                    </div>
                    <label class="flex items-center gap-2 text-sm text-slate-700"><input v-model="customerForm.accepts_email" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-brand-600" /> Le client accepte d'être prévenu par e-mail du suivi de sa réparation</label>
                    <div class="flex gap-2">
                        <button type="button" class="btn-secondary" @click="newCustomer = false">Annuler</button>
                        <button type="button" class="btn-primary" @click="createCustomer">Créer le client</button>
                    </div>
                </div>
            </div>
        </section>

        <!-- 2. Appareil -->
        <section class="card" :class="{ 'pointer-events-none opacity-50': !customer }">
            <div class="card-header">
                <h2 class="card-title flex items-center gap-3"><span class="flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold" :class="device ? 'bg-emerald-500 text-white' : 'bg-brand-600 text-white'"><Check v-if="device" class="h-4 w-4" /><template v-else>2</template></span>Appareil</h2>
            </div>
            <div v-if="customer" class="space-y-4 p-6">
                <div v-if="customer.devices.length" class="grid gap-3 sm:grid-cols-2">
                    <button v-for="d in customer.devices" :key="d.id" type="button" class="flex items-start gap-3 rounded-xl p-4 text-left ring-1 transition"
                        :class="deviceId === d.id ? 'bg-brand-50/60 ring-2 ring-brand-500' : 'ring-slate-200 hover:bg-slate-50'" @click="deviceId = d.id; newDevice = false">
                        <Smartphone class="mt-0.5 h-5 w-5 text-slate-400" />
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium text-slate-900">{{ d.label }}</span>
                            <span class="block truncate text-xs text-slate-500">{{ d.type_label }}<template v-if="d.serial_number"> · {{ d.serial_number }}</template><template v-if="d.imei"> · {{ d.imei }}</template></span>
                            <Badge v-if="d.warranty" color="emerald" class="mt-2"><ShieldCheck class="h-3 w-3" /> Sous garantie jusqu'au {{ date(d.warranty.until) }}</Badge>
                        </span>
                    </button>
                </div>
                <button v-if="!newDevice" type="button" class="btn-secondary" @click="newDevice = true; deviceId = null"><Plus class="h-4 w-4" /> Nouvel appareil</button>
                <div v-else class="rounded-xl bg-slate-50 p-5 ring-1 ring-slate-200">
                    <DeviceFields v-model="deviceForm" :types="deviceTypes" :errors="deviceErrors" />
                    <div class="mt-4 flex gap-2">
                        <button v-if="customer.devices.length" type="button" class="btn-secondary" @click="newDevice = false">Annuler</button>
                        <button type="button" class="btn-primary" @click="createDevice">Ajouter l'appareil</button>
                    </div>
                </div>
                <div v-if="device?.warranty" class="flex items-start gap-3 rounded-xl bg-emerald-50 p-4 text-sm text-emerald-800 ring-1 ring-emerald-600/20">
                    <ShieldCheck class="h-5 w-5 shrink-0 text-emerald-500" />
                    Cet appareil est sous garantie (réparation {{ device.warranty.ticket }}). Le ticket sera marqué « retour sous garantie ».
                </div>
            </div>
        </section>

        <!-- 3. Dépôt -->
        <section class="card" :class="{ 'pointer-events-none opacity-50': !device }">
            <div class="card-header"><h2 class="card-title flex items-center gap-3"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">3</span>Panne et état de l'appareil</h2></div>
            <div v-if="device" class="space-y-6 p-6">
                <FormField id="problem" label="Panne décrite par le client" required :error="form.errors.problem">
                    <textarea id="problem" v-model="form.problem" rows="3" class="input" placeholder="Ex. : écran cassé suite à une chute, ne s'allume plus…" />
                </FormField>
                <TextInput id="accessories" v-model="form.accessories" label="Accessoires laissés" help="Chargeur, coque, carte SD, sacoche…" :error="form.errors.accessories" />

                <div>
                    <div class="label">Checklist d'entrée</div>
                    <ChecklistEditor v-model="form.checklist" :states="checklistStates" />
                </div>

                <div class="grid gap-6 lg:grid-cols-2">
                    <div>
                        <div class="label">Code de déverrouillage</div>
                        <div class="mb-3 flex flex-wrap gap-2">
                            <button v-for="(l, k) in unlockTypes" :key="k" type="button" class="rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition" :class="form.unlock_type === k ? 'bg-brand-600 text-white ring-brand-600' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50'" @click="form.unlock_type = k">{{ l }}</button>
                        </div>
                        <PatternLock v-if="form.unlock_type === 'pattern'" v-model="form.unlock_code" />
                        <input v-else-if="form.unlock_type !== 'none'" v-model="form.unlock_code" :type="form.unlock_type === 'pin' ? 'tel' : 'text'" class="input font-mono" autocomplete="off" :placeholder="unlockTypes[form.unlock_type]" />
                        <p v-if="form.errors.unlock_code" class="mt-1.5 text-sm text-red-600">{{ form.errors.unlock_code }}</p>
                        <p class="mt-2 text-xs text-slate-500">Chiffré, visible seulement par les personnes autorisées, effacé automatiquement à la clôture du ticket.</p>
                    </div>
                    <div>
                        <div class="label">Photos de l'appareil au dépôt</div>
                        <div class="grid grid-cols-4 gap-2">
                            <div v-for="(src, i) in previews" :key="src" class="group relative aspect-square overflow-hidden rounded-lg ring-1 ring-slate-200">
                                <img :src="src" class="h-full w-full object-cover" alt="" />
                                <button type="button" class="absolute top-1 right-1 rounded-full bg-slate-900/70 p-1 text-white" aria-label="Retirer" @click="removePhoto(i)"><X class="h-3 w-3" /></button>
                            </div>
                            <label class="flex aspect-square cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed border-slate-300 text-slate-400 transition hover:border-brand-400 hover:text-brand-600">
                                <Camera class="h-6 w-6" /><span class="mt-1 text-[11px] font-medium">Ajouter</span>
                                <input type="file" accept="image/*" capture="environment" multiple class="sr-only" @change="addPhotos" />
                            </label>
                        </div>
                        <p v-if="Object.keys(form.errors).some((k) => k.startsWith('photos'))" class="mt-1.5 text-sm text-red-600">Une photo est invalide (12 Mo maximum).</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- 4. Suivi -->
        <section class="card" :class="{ 'pointer-events-none opacity-50': !device }">
            <div class="card-header"><h2 class="card-title flex items-center gap-3"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">4</span>Prix, délai et technicien</h2></div>
            <div v-if="device" class="grid gap-5 p-6 sm:grid-cols-2 lg:grid-cols-5">
                <TextInput id="estimated_price" v-model="form.estimated_price" label="Prix estimé (€ TTC)" type="number" :error="form.errors.estimated_price" />
                <TextInput id="deposit_amount" v-model="form.deposit_amount" label="Acompte reçu (€)" type="number" :error="form.errors.deposit_amount" />
                <TextInput id="due_at" v-model="form.due_at" label="Date prévue" type="date" :error="form.errors.due_at" />
                <FormField id="priority" label="Priorité">
                    <select id="priority" v-model="form.priority" class="input"><option v-for="(l, k) in priorities" :key="k" :value="k">{{ l }}</option></select>
                </FormField>
                <FormField v-if="can('tickets.assign')" id="assigned_to" label="Technicien">
                    <select id="assigned_to" v-model="form.assigned_to" class="input"><option :value="null">Non assigné</option><option v-for="t in technicians" :key="t.id" :value="t.id">{{ t.name }}</option></select>
                </FormField>
            </div>
        </section>

        <!-- 5. Signature -->
        <section class="card" :class="{ 'pointer-events-none opacity-50': !device }">
            <div class="card-header"><h2 class="card-title flex items-center gap-3"><span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-600 text-xs font-bold text-white">5</span>Signature du client</h2></div>
            <div v-if="device" class="grid gap-6 p-6 lg:grid-cols-2">
                <div class="rounded-xl bg-slate-50 p-4 text-sm whitespace-pre-line text-slate-600 ring-1 ring-slate-200">{{ intakeTerms }}</div>
                <SignaturePad v-model="form.signature" />
            </div>
        </section>

        <div class="sticky bottom-0 -mx-4 flex items-center justify-end gap-2 border-t border-slate-200 bg-white/95 px-4 py-4 backdrop-blur sm:mx-0 sm:rounded-2xl sm:ring-1 sm:ring-slate-200">
            <span v-if="!ready" class="mr-auto hidden text-sm text-slate-500 sm:block">Choisissez un client, un appareil et décrivez la panne.</span>
            <Link :href="route('tickets.index')" class="btn-secondary">Annuler</Link>
            <button type="submit" class="btn-primary" :disabled="!ready || form.processing"><Loader2 v-if="form.processing" class="h-4 w-4 animate-spin" /> Créer le ticket</button>
        </div>
    </form>
</template>
