<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowDownToLine, ArrowUpFromLine, Banknote, Coins, CreditCard, FileText, History, Lock, Minus, Plus, Printer, Receipt, ScanBarcode, ShoppingBasket, Store, Trash2, Wallet } from '@lucide/vue';
import PageHeader from '../../Components/PageHeader.vue';
import Modal from '../../Components/Modal.vue';
import CustomerSearch from '../../Components/CustomerSearch.vue';
import { api } from '../../Composables/api';
import { money } from '../../Composables/format';
import { formatDateTime, useAuth } from '../../Composables/useAuth';

const props = defineProps({
    registers: Array, register: Object, session: Object, quick: Array, methods: Object, methodsWithCustomer: Object,
    vatCodes: Array, cashLimit: [String, Number], pointsEnabled: Boolean, lastSale: Object,
});
const { can } = useAuth();
const page = usePage();
const round = (n) => Math.round((Number(n) + Number.EPSILON) * 100) / 100;

// Ouverture
const openForm = useForm({ register_id: props.register?.id, opening_float: '150' });
const openRegister = () => openForm.post(route('pos.open'), { preserveScroll: true });
const switchRegister = (id) => router.post(route('pos.register'), { register_id: id }, { preserveScroll: true });

// Panier
const cart = ref([]);
const customer = ref(null);
const documentType = ref('receipt');
const rateOf = (code) => Number(props.vatCodes.find((v) => v.code === code)?.rate ?? 0);
function add(p) {
    const existing = p.id && cart.value.find((l) => l.product_id === p.id && Number(l.unit_price) === Number(p.price));
    if (existing) existing.quantity = Number(existing.quantity) + 1;
    else cart.value.push({ product_id: p.id ?? null, description: p.name, sku: p.sku, quantity: 1, unit_price: p.price, discount_percent: 0, vat_code: p.vat_code ?? 'standard', available: p.available ?? null, track: p.track_stock ?? false });
}
const lineTotal = (l) => round(Number(l.quantity || 0) * Number(l.unit_price || 0) * (1 - Number(l.discount_percent || 0) / 100));
const total = computed(() => round(cart.value.reduce((s, l) => s + lineTotal(l), 0)));
const vat = computed(() => round(cart.value.reduce((s, l) => { const r = rateOf(l.vat_code); return s + lineTotal(l) - lineTotal(l) / (1 + r / 100); }, 0)));
const itemsCount = computed(() => cart.value.reduce((s, l) => s + Number(l.quantity || 0), 0));
watch(customer, (c) => { if (!c) documentType.value = 'receipt'; });
const clearCart = () => { cart.value = []; customer.value = null; documentType.value = 'receipt'; };

// Recherche / douchette
const q = ref('');
const results = ref([]);
const searchInput = ref(null);
let t;
watch(q, (v) => {
    clearTimeout(t);
    if (v.trim().length < 2) return (results.value = []);
    t = setTimeout(async () => (results.value = await api(route('products.lookup', { q: v }))), 200);
});
async function scan() {
    const term = q.value.trim();
    if (!term) return;
    const found = await api(route('products.lookup', { q: term }));
    const exact = found.find((p) => p.sku === term) ?? (found.length === 1 ? found[0] : null);
    if (exact) { add(exact); q.value = ''; results.value = []; } else results.value = found;
}
function pick(p) { add(p); q.value = ''; results.value = []; nextTick(() => searchInput.value?.focus()); }

// Article libre
const free = ref(null);
const addFree = () => { if (free.value.description && free.value.unit_price) { add({ name: free.value.description, price: free.value.unit_price, vat_code: free.value.vat_code }); free.value = null; } };

// Paiement
const paying = ref(false);
const availableMethods = computed(() => (customer.value ? props.methodsWithCustomer : props.methods));
const payments = ref([]);
const cashGiven = ref('');
const paid = computed(() => round(payments.value.reduce((s, p) => s + Number(p.amount || 0), 0)));
const remaining = computed(() => round(total.value - paid.value));
const cashPart = computed(() => round(payments.value.filter((p) => p.method === 'cash').reduce((s, p) => s + Number(p.amount || 0), 0)));
const change = computed(() => (cashGiven.value && cashPart.value ? round(Number(cashGiven.value) - cashPart.value) : 0));
const icons = { cash: Banknote, card: CreditCard, points: Coins, check: FileText, other: Wallet };
function startPayment() { payments.value = []; cashGiven.value = ''; paying.value = true; }
function addMethod(method) {
    const amount = remaining.value > 0 ? remaining.value : 0;
    const existing = payments.value.find((p) => p.method === method);
    if (existing) existing.amount = round(Number(existing.amount) + amount);
    else payments.value.push({ method, amount });
}
const checkout = useForm({});
function confirmPayment() {
    checkout.transform(() => ({
        session_id: props.session.id, customer_id: customer.value?.id ?? null, document: documentType.value, cash_given: cashGiven.value || null,
        lines: cart.value.map(({ product_id, description, quantity, unit_price, discount_percent, vat_code }) => ({ product_id, description, quantity, unit_price, discount_percent, vat_code })),
        payments: payments.value.filter((p) => Number(p.amount) > 0),
    })).post(route('pos.checkout'), { preserveScroll: true, onSuccess: () => { paying.value = false; clearCart(); } });
}

// Ticket à imprimer après la vente
const printReceipt = (id) => window.open(route('pos.sales.print', id), 'receipt', 'width=420,height=720');
watch(() => page.props.flash?.pos_receipt, (id) => id && printReceipt(id));
onMounted(() => { if (page.props.flash?.pos_receipt) printReceipt(page.props.flash.pos_receipt); searchInput.value?.focus(); });

// Mouvements d'espèces
const cashModal = ref(null);
const cashForm = useForm({ type: 'out', amount: '', reason: '' });
const openCash = (type) => { cashForm.reset(); cashForm.type = type; cashModal.value = type; };
const saveCash = () => cashForm.post(route('pos.sessions.cash', props.session.id), { preserveScroll: true, onSuccess: () => (cashModal.value = null) });
</script>

<template>
    <Head title="Caisse" />
    <PageHeader title="Caisse" :subtitle="session ? `${register.name} · ouverte le ${formatDateTime(session.opened_at)} par ${session.opened_by}` : 'Ventes au comptoir : douchette, ticket ou facture, espèces, carte ou points.'" :icon="Store">
        <select v-if="registers.length > 1" class="input w-auto" :value="register?.id" aria-label="Caisse" @change="switchRegister($event.target.value)"><option v-for="r in registers" :key="r.id" :value="r.id">{{ r.name }}</option></select>
        <Link :href="route('pos.sales.index')" class="btn-secondary"><History class="h-4 w-4" /> Tickets</Link>
        <template v-if="session">
            <button v-if="can('pos.cash_movement')" type="button" class="btn-secondary" @click="openCash('in')"><ArrowDownToLine class="h-4 w-4" /> Entrée</button>
            <button v-if="can('pos.cash_movement')" type="button" class="btn-secondary" @click="openCash('out')"><ArrowUpFromLine class="h-4 w-4" /> Sortie</button>
            <Link :href="route('pos.sessions.show', session.id)" class="btn-secondary"><Lock class="h-4 w-4" /> Rapport / clôture</Link>
        </template>
    </PageHeader>

    <!-- Caisse fermée -->
    <div v-if="!session" class="mx-auto max-w-md">
        <div class="card p-8 text-center">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-brand-600"><Lock class="h-7 w-7" /></div>
            <h2 class="text-lg font-semibold">La caisse « {{ register?.name }} » est fermée</h2>
            <p class="mt-1 text-sm text-slate-500">Comptez le fond de caisse pour ouvrir la session.</p>
            <div v-if="can('pos.open')" class="mt-6 text-left">
                <label class="label" for="float">Fond de caisse (€)</label>
                <input id="float" v-model="openForm.opening_float" inputmode="decimal" class="input text-lg" />
                <p v-if="openForm.errors.register" class="mt-1 text-sm text-red-600">{{ openForm.errors.register }}</p>
                <button type="button" class="btn-primary mt-4 w-full justify-center" :disabled="openForm.processing" @click="openRegister">Ouvrir la caisse</button>
            </div>
            <p v-else class="mt-4 text-sm text-slate-500">Vous n'avez pas le droit d'ouvrir une caisse.</p>
            <Link :href="route('pos.sessions.index')" class="link mt-4 inline-block text-sm">Historique des clôtures</Link>
        </div>
    </div>

    <div v-else class="grid gap-6 xl:grid-cols-5">
        <!-- Articles -->
        <div class="space-y-4 xl:col-span-3">
            <div class="card p-4">
                <div class="relative">
                    <ScanBarcode class="pointer-events-none absolute top-1/2 left-3 h-5 w-5 -translate-y-1/2 text-slate-400" />
                    <input ref="searchInput" v-model="q" class="input py-3 pl-11 text-base" placeholder="Scanner un code-barres ou rechercher un article…" aria-label="Rechercher un article" @keydown.enter.prevent="scan" />
                    <ul v-if="results.length" class="absolute z-20 mt-1 max-h-80 w-full overflow-auto rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200">
                        <li v-for="p in results" :key="p.id">
                            <button type="button" class="flex w-full items-center justify-between gap-3 px-4 py-2.5 text-left hover:bg-slate-50" @click="pick(p)">
                                <span><span class="font-medium text-slate-900">{{ p.name }}</span><span class="block text-xs text-slate-500">{{ p.sku }}<span v-if="p.track_stock"> · {{ p.available }} en stock</span></span></span>
                                <span class="font-semibold tabular-nums">{{ money(p.price) }}</span>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                <button v-for="p in quick" :key="p.id" type="button" class="card flex min-h-24 flex-col justify-between p-3 text-left transition hover:-translate-y-0.5 hover:ring-brand-300" @click="add(p)">
                    <span class="line-clamp-2 text-sm font-medium text-slate-800">{{ p.name }}</span>
                    <span class="mt-2 flex items-end justify-between"><span class="text-base font-bold text-slate-900">{{ money(p.price) }}</span><span v-if="p.points" class="rounded bg-violet-50 px-1.5 text-xs font-medium text-violet-700">{{ p.points }} pts</span></span>
                </button>
                <button type="button" class="card flex min-h-24 flex-col items-center justify-center gap-1 border-2 border-dashed border-slate-200 p-3 text-sm text-slate-500 shadow-none hover:border-brand-300 hover:text-brand-700" @click="free = { description: '', unit_price: '', vat_code: 'standard' }"><Plus class="h-5 w-5" /> Article libre</button>
            </div>
            <div class="card grid grid-cols-2 gap-4 p-4 text-sm sm:grid-cols-4">
                <div><div class="text-slate-500">Ventes</div><div class="text-lg font-bold">{{ session.report.sales_count }}</div></div>
                <div><div class="text-slate-500">Chiffre</div><div class="text-lg font-bold">{{ money(session.report.total) }}</div></div>
                <div><div class="text-slate-500">Espèces attendues</div><div class="text-lg font-bold">{{ money(session.report.expected_cash) }}</div></div>
                <div v-if="lastSale"><div class="text-slate-500">Dernier ticket</div><button type="button" class="link inline-flex items-center gap-1 font-semibold" @click="printReceipt(lastSale.id)"><Printer class="h-4 w-4" /> {{ lastSale.number.split('-').pop() }}</button></div>
            </div>
        </div>

        <!-- Panier -->
        <div class="xl:col-span-2">
            <div class="card flex flex-col xl:sticky xl:top-6">
                <div class="border-b border-slate-100 p-4"><CustomerSearch v-model="customer" placeholder="Client (facultatif) : nom, téléphone…" /></div>
                <ul class="max-h-[46vh] divide-y divide-slate-100 overflow-y-auto">
                    <li v-for="(l, i) in cart" :key="i" class="p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0"><div class="font-medium text-slate-900">{{ l.description }}</div><div class="text-xs text-slate-500">{{ l.sku }}<span v-if="l.track && l.available !== null && l.quantity > l.available" class="text-amber-700"> · stock : {{ l.available }}</span></div></div>
                            <div class="text-right font-semibold tabular-nums">{{ money(lineTotal(l)) }}</div>
                        </div>
                        <div class="mt-2 flex items-center gap-2">
                            <button type="button" class="btn-icon" aria-label="Moins" @click="l.quantity > 1 ? l.quantity-- : cart.splice(i, 1)"><Minus class="h-4 w-4" /></button>
                            <input v-model="l.quantity" inputmode="decimal" class="input w-14 text-center" aria-label="Quantité" />
                            <button type="button" class="btn-icon" aria-label="Plus" @click="l.quantity++"><Plus class="h-4 w-4" /></button>
                            <input v-model="l.unit_price" inputmode="decimal" class="input w-24 text-right" aria-label="Prix unitaire TVAC" />
                            <div class="relative w-20"><input v-model="l.discount_percent" inputmode="decimal" class="input pr-6 text-right" aria-label="Remise %" /><span class="absolute top-1/2 right-2 -translate-y-1/2 text-xs text-slate-400">%</span></div>
                            <button type="button" class="btn-icon ml-auto hover:text-red-600" aria-label="Retirer" @click="cart.splice(i, 1)"><Trash2 class="h-4 w-4" /></button>
                        </div>
                    </li>
                    <li v-if="!cart.length" class="flex flex-col items-center gap-2 p-10 text-center text-sm text-slate-500"><ShoppingBasket class="h-8 w-8 text-slate-300" /> Scannez ou touchez un article pour commencer.</li>
                </ul>
                <div class="space-y-3 border-t border-slate-100 p-4">
                    <div class="flex justify-between text-sm text-slate-500"><span>{{ itemsCount }} article(s) · dont TVA</span><span class="tabular-nums">{{ money(vat) }}</span></div>
                    <div class="flex items-end justify-between"><span class="font-semibold">Total TVAC</span><span class="text-3xl font-bold tabular-nums">{{ money(total) }}</span></div>
                    <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-100 p-1 text-sm font-medium">
                        <button type="button" class="flex items-center justify-center gap-1 rounded-lg py-2" :class="documentType === 'receipt' ? 'bg-white shadow' : 'text-slate-600'" @click="documentType = 'receipt'"><Receipt class="h-4 w-4" /> Ticket</button>
                        <button type="button" class="flex items-center justify-center gap-1 rounded-lg py-2" :class="documentType === 'invoice' ? 'bg-white shadow' : 'text-slate-600'" :disabled="!customer" :title="customer ? '' : 'Choisissez un client pour une facture'" @click="documentType = 'invoice'"><FileText class="h-4 w-4" /> Facture</button>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" class="btn-secondary" :disabled="!cart.length" @click="clearCart">Vider</button>
                        <button type="button" class="btn-primary flex-1 justify-center py-3 text-base" :disabled="!cart.length || total <= 0 || !can('pos.create')" @click="startPayment">Encaisser {{ money(total) }}</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <Modal :show="paying" :title="`Encaisser ${money(total)}`" @close="paying = false">
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
            <button v-for="(label, key) in availableMethods" :key="key" type="button" class="flex flex-col items-center gap-1 rounded-xl p-3 text-sm font-medium ring-1 ring-slate-200 hover:bg-brand-50 hover:ring-brand-300" @click="addMethod(key)"><component :is="icons[key] ?? Wallet" class="h-5 w-5" /> {{ label }}</button>
        </div>
        <ul v-if="payments.length" class="mt-4 space-y-2">
            <li v-for="(p, i) in payments" :key="i" class="flex items-center gap-3">
                <span class="w-28 text-sm font-medium">{{ availableMethods[p.method] }}</span>
                <input v-model="p.amount" inputmode="decimal" class="input flex-1 text-right" :aria-label="`Montant ${availableMethods[p.method]}`" />
                <button type="button" class="btn-icon hover:text-red-600" aria-label="Retirer" @click="payments.splice(i, 1)"><Trash2 class="h-4 w-4" /></button>
            </li>
        </ul>
        <div v-if="cashPart > 0" class="mt-4 rounded-xl bg-emerald-50 p-4">
            <label class="label" for="given">Montant reçu en espèces</label>
            <div class="flex flex-wrap gap-2">
                <input id="given" v-model="cashGiven" inputmode="decimal" class="input w-32 text-right text-lg" :placeholder="money(cashPart)" />
                <button v-for="v in [5, 10, 20, 50, 100]" :key="v" type="button" class="btn-secondary" :disabled="v < cashPart" @click="cashGiven = v">{{ v }} €</button>
            </div>
            <div v-if="change > 0" class="mt-3 text-lg font-bold text-emerald-800">Rendu : {{ money(change) }}</div>
        </div>
        <div class="mt-4 flex justify-between text-sm" :class="remaining === 0 ? 'text-emerald-700' : 'text-amber-700'"><span>{{ remaining > 0 ? 'Reste à payer' : remaining < 0 ? 'Trop perçu' : 'Paiement complet' }}</span><span class="font-semibold tabular-nums">{{ money(Math.abs(remaining)) }}</span></div>
        <p v-if="documentType === 'invoice'" class="mt-2 text-sm text-slate-500">Une facture est émise au nom de {{ customer?.display_name }}.</p>
        <p v-if="Object.keys(checkout.errors).length" class="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ Object.values(checkout.errors)[0] }}</p>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="paying = false">Annuler</button><button type="button" class="btn-primary" :disabled="remaining !== 0 || checkout.processing" @click="confirmPayment">Valider le paiement</button></div>
    </Modal>

    <Modal :show="!!free" title="Article libre" @close="free = null">
        <div v-if="free" class="grid gap-4 sm:grid-cols-3">
            <div class="sm:col-span-3"><label class="label" for="f-d">Désignation</label><input id="f-d" v-model="free.description" class="input" /></div>
            <div><label class="label" for="f-p">Prix TVAC (€)</label><input id="f-p" v-model="free.unit_price" inputmode="decimal" class="input" /></div>
            <div class="sm:col-span-2"><label class="label" for="f-v">TVA</label><select id="f-v" v-model="free.vat_code" class="input"><option v-for="v in vatCodes" :key="v.code" :value="v.code">{{ v.label }} ({{ Number(v.rate) }} %)</option></select></div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="free = null">Annuler</button><button type="button" class="btn-primary" @click="addFree">Ajouter</button></div>
    </Modal>

    <Modal :show="!!cashModal" :title="cashModal === 'in' ? 'Entrée d\'espèces' : 'Sortie d\'espèces'" @close="cashModal = null">
        <div class="grid gap-4 sm:grid-cols-3">
            <div><label class="label" for="cm-a">Montant (€)</label><input id="cm-a" v-model="cashForm.amount" inputmode="decimal" class="input" /><p v-if="cashForm.errors.amount" class="mt-1 text-sm text-red-600">{{ cashForm.errors.amount }}</p></div>
            <div class="sm:col-span-2"><label class="label" for="cm-r">Motif</label><input id="cm-r" v-model="cashForm.reason" class="input" :placeholder="cashModal === 'in' ? 'Apport de monnaie' : 'Dépôt en banque, achat de fournitures…'" /><p v-if="cashForm.errors.reason" class="mt-1 text-sm text-red-600">{{ cashForm.errors.reason }}</p></div>
        </div>
        <div class="mt-6 flex justify-end gap-2"><button type="button" class="btn-secondary" @click="cashModal = null">Annuler</button><button type="button" class="btn-primary" :disabled="cashForm.processing" @click="saveCash">Enregistrer</button></div>
    </Modal>
</template>
