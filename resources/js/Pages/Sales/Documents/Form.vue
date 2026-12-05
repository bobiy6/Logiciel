<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, FileText, Package, Plus, Receipt, Search, Send, Stamp, Trash2, X } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Modal from '../../../Components/Modal.vue';
import { api } from '../../../Composables/api';
import { money } from '../../../Composables/format';
import { previewTotals, priceModes } from '../../../Composables/sales';

const props = defineProps({
    kind: String, document: Object, vatRates: Array, regimes: Object, canViewCost: Boolean, preset: Object, store: Object, eu: Array,
});

const isQuote = props.kind === 'quote';
const isCredit = props.kind === 'credit_note';
const d = props.document ?? {};
const rates = Object.fromEntries(props.vatRates.map((r) => [r.code, r]));
const blankLine = () => ({ product_id: null, product_type: 'goods', description: '', quantity: '1', unit_price: '', discount_percent: '0', vat_code: 'standard', unit_cost: null });

const customer = ref(d.customer ?? props.preset?.customer ?? null);
const ticket = d.ticket ?? props.preset?.ticket ?? null;
const form = useForm({
    customer_id: customer.value?.id ?? null,
    ticket_id: ticket?.id ?? null,
    price_mode: d.price_mode ?? props.preset?.price_mode ?? 'gross',
    vat_regime: d.vat_regime ?? props.preset?.vat_regime ?? (props.store.vat_subject ? 'normal' : 'franchise'),
    title: d.title ?? '',
    notes: d.notes ?? '',
    internal_notes: d.internal_notes ?? '',
    valid_until: d.valid_until ?? '',
    supply_date: d.supply_date ?? '',
    due_date: d.due_date ?? '',
    lines: d.lines?.length ? d.lines.map((l) => ({ ...blankLine(), ...l })) : [blankLine()],
    send: false,
    issue: false,
});

const title = computed(() => {
    const base = { quote: 'devis', invoice: 'facture', credit_note: 'note de crédit' }[props.kind];
    if (!props.document) return `Nouveau ${isQuote ? 'devis' : 'brouillon de ' + base}`;
    return isQuote ? `Modifier le devis ${d.number}` : `Brouillon de ${base}${d.credited ? ' — facture ' + d.credited.number : ''}`;
});
const hasMargin = computed(() => form.vat_regime === 'normal' && form.lines.some((l) => l.vat_scheme === 'margin'));
const totals = computed(() => previewTotals(form.lines, form.price_mode, rates, form.vat_regime === 'normal'));
const lineTotal = (l) => Math.round((Number(l.quantity) || 0) * (Number(l.unit_price) || 0) * (100 - (Number(l.discount_percent) || 0))) / 100;
const lineError = (i, field) => form.errors[`lines.${i}.${field}`];

// --- Client ---
const customerQuery = ref('');
const customerResults = ref([]);
let ct;
watch(customerQuery, (q) => {
    clearTimeout(ct);
    if (q.trim().length < 2) return (customerResults.value = []);
    ct = setTimeout(async () => (customerResults.value = await api(route('customers.lookup', { q }))), 250);
});
function pickCustomer(c) {
    customer.value = c;
    form.customer_id = c.id;
    form.ticket_id = null;
    customerQuery.value = '';
    customerResults.value = [];
    form.price_mode = c.type === 'company' ? 'net' : 'gross';
    const prefix = (c.vat_number ?? '').replace(/\s/g, '').slice(0, 2).toUpperCase().replace('EL', 'GR');
    form.vat_regime = !props.store.vat_subject ? 'franchise'
        : c.type === 'company' && prefix && prefix !== props.store.country_code && props.eu.includes(prefix) ? 'intra_eu' : 'normal';
}

// --- Conversion des prix si on change de mode ---
watch(() => form.price_mode, (mode, old) => {
    if (!old || mode === old) return;
    form.lines.forEach((l) => {
        const r = Number(rates[l.vat_code]?.rate ?? 0) / 100;
        if (l.unit_price === '' || l.unit_price === null) return;
        const v = mode === 'net' ? Number(l.unit_price) / (1 + r) : Number(l.unit_price) * (1 + r);
        l.unit_price = String(Math.round(v * 10000) / 10000);
    });
});

// --- Catalogue ---
const catalogue = ref({ open: false, index: null, q: '', results: [], loading: false });
let pt;
watch(() => catalogue.value.q, (q) => {
    clearTimeout(pt);
    pt = setTimeout(async () => {
        catalogue.value.loading = true;
        catalogue.value.results = await api(route('products.lookup', { q }));
        catalogue.value.loading = false;
    }, 200);
});
function openCatalogue(index = null) {
    catalogue.value = { open: true, index, q: '', results: [], loading: true };
    api(route('products.lookup', { q: '' })).then((r) => { catalogue.value.results = r; catalogue.value.loading = false; });
}
function pickProduct(p) {
    const r = Number(rates[p.vat_code]?.rate ?? 0) / 100;
    const price = form.price_mode === 'net' ? Math.round((Number(p.price) / (1 + r)) * 10000) / 10000 : Number(p.price);
    const line = { ...blankLine(), product_id: p.id, product_type: p.type, description: p.name, unit_price: String(price), vat_code: p.vat_code, unit_cost: p.cost_price, vat_scheme: p.vat_scheme };
    const i = catalogue.value.index;
    if (i !== null && form.lines[i] && !form.lines[i].description) form.lines[i] = line;
    else {
        const empty = form.lines.findIndex((l) => !l.description && !l.unit_price);
        if (empty >= 0) form.lines[empty] = line;
        else form.lines.push(line);
    }
    catalogue.value.open = false;
}

const addLine = () => form.lines.push(blankLine());
const removeLine = (i) => { form.lines.splice(i, 1); if (!form.lines.length) addLine(); };
const move = (i, dir) => { const j = i + dir; if (j < 0 || j >= form.lines.length) return; const [l] = form.lines.splice(i, 1); form.lines.splice(j, 0, l); };

// --- Enregistrement ---
const confirmIssue = ref(false);
function save(action = null) {
    form.send = action === 'send';
    form.issue = action === 'issue';
    confirmIssue.value = false;
    const lines = form.lines.filter((l) => l.description || l.unit_price);
    form.transform((data) => ({ ...data, lines })).submit(
        props.document ? 'put' : 'post',
        props.document
            ? route(isQuote ? 'quotes.update' : 'invoices.update', d.id)
            : route(isQuote ? 'quotes.store' : 'invoices.store'),
        { preserveScroll: true },
    );
}
const cancelUrl = computed(() => (props.document ? route(isQuote ? 'quotes.show' : 'invoices.show', d.id) : route(isQuote ? 'quotes.index' : 'invoices.index')));
const lineErrors = computed(() => Object.keys(form.errors).some((k) => k.startsWith('lines')));
</script>

<template>
    <Head :title="title" />
    <PageHeader :title="title" :icon="isQuote ? FileText : Receipt"
        :subtitle="isQuote ? 'Le devis peut être modifié tant que le client n\'a pas répondu.' : 'Un brouillon reste modifiable. Une fois émis, le document est figé et numéroté.'">
        <Link :href="cancelUrl" class="btn-secondary">Annuler</Link>
    </PageHeader>

    <div v-if="form.errors.invoice || form.errors.quote" class="mb-6 rounded-xl bg-red-50 p-4 text-sm text-red-800 ring-1 ring-red-600/20">{{ form.errors.invoice || form.errors.quote }}</div>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_340px]">
        <div class="space-y-6">
            <!-- Client -->
            <section class="card p-6">
                <h2 class="card-title mb-4">Client</h2>
                <div v-if="customer" class="flex items-start justify-between gap-4 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
                    <div>
                        <div class="font-semibold text-slate-900">{{ customer.display_name }}</div>
                        <div class="text-sm text-slate-500">{{ [customer.email, customer.phone, customer.city].filter(Boolean).join(' · ') }}</div>
                        <div v-if="customer.vat_number" class="text-sm text-slate-500">TVA {{ customer.vat_number }}</div>
                        <div v-if="ticket && form.ticket_id" class="mt-2 text-sm text-brand-700">Lié au ticket <span class="font-mono font-semibold">{{ ticket.number }}</span> — {{ ticket.device }}</div>
                    </div>
                    <button v-if="!isCredit" type="button" class="btn-icon" aria-label="Changer de client" @click="customer = null; form.customer_id = null"><X class="h-4 w-4" /></button>
                </div>
                <div v-else class="relative">
                    <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input v-model="customerQuery" class="input pl-9" placeholder="Rechercher un client : nom, téléphone, e-mail…" autofocus />
                    <ul v-if="customerResults.length" class="absolute z-20 mt-1 max-h-72 w-full overflow-auto rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200">
                        <li v-for="c in customerResults" :key="c.id">
                            <button type="button" class="w-full px-4 py-2.5 text-left hover:bg-slate-50" @click="pickCustomer(c)">
                                <div class="font-medium text-slate-900">{{ c.display_name }}</div>
                                <div class="text-xs text-slate-500">{{ [c.phone, c.email, c.city].filter(Boolean).join(' · ') }}</div>
                            </button>
                        </li>
                    </ul>
                    <p class="mt-2 text-sm text-slate-500">Client introuvable ? <Link :href="route('customers.create')" class="link">Créer une fiche client</Link></p>
                </div>
                <p v-if="form.errors.customer_id" class="mt-2 text-sm text-red-600">{{ form.errors.customer_id }}</p>
            </section>

            <!-- Lignes -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Lignes</h2>
                    <div class="flex gap-2">
                        <button type="button" class="btn-secondary" @click="openCatalogue()"><Package class="h-4 w-4" /> Depuis le catalogue</button>
                        <button type="button" class="btn-secondary" @click="addLine"><Plus class="h-4 w-4" /> Ligne libre</button>
                    </div>
                </div>
                <div class="divide-y divide-slate-100">
                    <div v-for="(l, i) in form.lines" :key="i" class="grid grid-cols-2 gap-3 p-4 sm:grid-cols-3 sm:px-6 lg:grid-cols-[90px_130px_90px_minmax(0,1fr)_120px_auto] lg:items-start">
                        <div class="col-span-full">
                            <label class="label sr-only">Description</label>
                            <textarea v-model="l.description" rows="2" class="input min-h-10 resize-y" placeholder="Description (pièce, main-d'œuvre…)" />
                            <p v-if="lineError(i, 'description')" class="mt-1 text-xs text-red-600">{{ lineError(i, 'description') }}</p>
                            <p v-if="l.product_id" class="mt-1 text-xs text-slate-400">Article du catalogue{{ canViewCost && l.unit_cost ? ` · coût ${money(l.unit_cost)} HTVA` : '' }}<span v-if="l.vat_scheme === 'margin'" class="text-violet-600"> · occasion, TVA sur la marge</span></p>
                        </div>
                        <div><label class="label lg:sr-only">Qté</label><input v-model="l.quantity" inputmode="decimal" class="input text-right" aria-label="Quantité" /></div>
                        <div>
                            <label class="label lg:sr-only">Prix unitaire</label>
                            <input v-model="l.unit_price" inputmode="decimal" class="input text-right" :placeholder="form.price_mode === 'gross' ? 'TVAC' : 'HTVA'" aria-label="Prix unitaire" />
                            <p v-if="lineError(i, 'unit_price')" class="mt-1 text-xs text-red-600">{{ lineError(i, 'unit_price') }}</p>
                        </div>
                        <div><label class="label lg:sr-only">Remise %</label><input v-model="l.discount_percent" inputmode="decimal" class="input text-right" aria-label="Remise en %" title="Remise en %" /></div>
                        <div>
                            <label class="label lg:sr-only">TVA</label>
                            <select v-model="l.vat_code" class="input" aria-label="Taux de TVA" :disabled="form.vat_regime !== 'normal'">
                                <option v-for="r in vatRates" :key="r.code" :value="r.code">{{ r.rate }} % — {{ r.label }}</option>
                            </select>
                        </div>
                        <div class="flex h-10 items-center font-semibold text-slate-900 tabular-nums lg:justify-end">{{ money(lineTotal(l)) }}</div>
                        <div class="flex items-center gap-0.5">
                            <button type="button" class="btn-icon h-8 w-8" aria-label="Monter" @click="move(i, -1)"><ArrowUp class="h-4 w-4" /></button>
                            <button type="button" class="btn-icon h-8 w-8" aria-label="Descendre" @click="move(i, 1)"><ArrowDown class="h-4 w-4" /></button>
                            <button type="button" class="btn-icon h-8 w-8 hover:text-red-600" aria-label="Supprimer la ligne" @click="removeLine(i)"><Trash2 class="h-4 w-4" /></button>
                        </div>
                    </div>
                </div>
                <div class="border-t border-slate-100 px-6 py-3 text-xs text-slate-500">
                    Quantité, prix et remise acceptent les décimales. Une quantité négative sert à déduire un montant (reprise, acompte).
                    <span v-if="lineErrors" class="ml-1 font-medium text-red-600">Vérifiez les lignes en rouge.</span>
                </div>
            </section>

            <section class="card space-y-5 p-6">
                <div>
                    <label for="title" class="label">Objet</label>
                    <input id="title" v-model="form.title" class="input" placeholder="Ex. Réparation écran iPhone 13" />
                </div>
                <div>
                    <label for="notes" class="label">Remarques imprimées sur le document</label>
                    <textarea id="notes" v-model="form.notes" rows="3" class="input" placeholder="Conditions particulières, délai, garantie…" />
                </div>
                <div>
                    <label for="internal_notes" class="label">Note interne <span class="font-normal text-slate-400">(jamais visible par le client)</span></label>
                    <textarea id="internal_notes" v-model="form.internal_notes" rows="2" class="input" />
                </div>
            </section>
        </div>

        <!-- Colonne de droite -->
        <aside class="space-y-6 xl:sticky xl:top-24 xl:self-start">
            <section class="card space-y-4 p-6">
                <div>
                    <label for="price_mode" class="label">Saisie des prix</label>
                    <select id="price_mode" v-model="form.price_mode" class="input">
                        <option v-for="(label, key) in priceModes" :key="key" :value="key">{{ label }}</option>
                    </select>
                </div>
                <div>
                    <label for="vat_regime" class="label">Régime de TVA</label>
                    <select id="vat_regime" v-model="form.vat_regime" class="input">
                        <option v-for="(label, key) in regimes" :key="key" :value="key">{{ label }}</option>
                    </select>
                    <p v-if="form.vat_regime !== 'normal'" class="mt-1.5 text-xs text-amber-700">Aucune TVA facturée : la mention légale correspondante est ajoutée automatiquement.</p>
                </div>
                <div v-if="isQuote">
                    <label for="valid_until" class="label">Valable jusqu'au</label>
                    <input id="valid_until" v-model="form.valid_until" type="date" class="input" />
                </div>
                <template v-else>
                    <div>
                        <label for="supply_date" class="label">Date de prestation</label>
                        <input id="supply_date" v-model="form.supply_date" type="date" class="input" />
                        <p class="mt-1 text-xs text-slate-500">Vide = date d'émission.</p>
                    </div>
                    <div v-if="!isCredit">
                        <label for="due_date" class="label">Échéance</label>
                        <input id="due_date" v-model="form.due_date" type="date" class="input" />
                        <p class="mt-1 text-xs text-slate-500">Vide = délai de paiement des réglages.</p>
                    </div>
                </template>
            </section>

            <section class="card p-6">
                <dl class="space-y-2 text-sm">
                    <template v-if="!hasMargin">
                        <div class="flex justify-between text-slate-600"><dt>Total HTVA</dt><dd class="tabular-nums">{{ money(totals.net) }}</dd></div>
                        <div class="flex justify-between text-slate-600"><dt>TVA</dt><dd class="tabular-nums">{{ money(totals.vat) }}</dd></div>
                    </template>
                    <p v-else class="rounded-lg bg-violet-50 px-3 py-2 text-xs text-violet-800">Biens d'occasion sous le régime de la marge : la TVA sur ces lignes est calculée sur la marge et n'est pas détaillée sur le document.</p>
                    <div class="flex justify-between border-t border-slate-200 pt-3 text-lg font-bold text-slate-900"><dt>Total TVAC</dt><dd class="tabular-nums">{{ money(totals.gross) }}</dd></div>
                </dl>
                <p v-if="d.credited" class="mt-3 text-xs text-slate-500">Encore créditable sur la facture {{ d.credited.number }} : {{ money(d.credited.remaining) }}</p>
                <div class="mt-5 space-y-2">
                    <button type="button" class="btn-secondary w-full" :disabled="form.processing" @click="save()">Enregistrer {{ isQuote ? 'le devis' : 'le brouillon' }}</button>
                    <button v-if="isQuote" type="button" class="btn-primary w-full" :disabled="form.processing" @click="save('send')"><Send class="h-4 w-4" /> Enregistrer et envoyer</button>
                    <button v-else type="button" class="btn-primary w-full" :disabled="form.processing" @click="confirmIssue = true"><Stamp class="h-4 w-4" /> Enregistrer et émettre</button>
                </div>
            </section>
        </aside>
    </div>

    <Modal :show="catalogue.open" title="Ajouter depuis le catalogue" max-width="max-w-2xl" @close="catalogue.open = false">
        <div class="relative mb-4">
            <Search class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input v-model="catalogue.q" class="input pl-9" placeholder="Nom, référence, code-barres…" autofocus />
        </div>
        <ul class="max-h-96 divide-y divide-slate-100 overflow-auto">
            <li v-for="p in catalogue.results" :key="p.id">
                <button type="button" class="flex w-full items-center justify-between gap-4 px-2 py-3 text-left hover:bg-slate-50" @click="pickProduct(p)">
                    <div>
                        <div class="font-medium text-slate-900">{{ p.name }}</div>
                        <div class="text-xs text-slate-500">{{ [p.sku, p.type === 'service' ? 'Main-d\'œuvre' : 'Article'].filter(Boolean).join(' · ') }}</div>
                    </div>
                    <div class="text-right font-semibold tabular-nums">{{ money(p.price) }}<div class="text-xs font-normal text-slate-400">TVAC</div></div>
                </button>
            </li>
        </ul>
        <p v-if="!catalogue.loading && !catalogue.results.length" class="py-8 text-center text-sm text-slate-500">
            Aucun article. <Link :href="route('products.index')" class="link">Remplir le catalogue</Link>
        </p>
    </Modal>

    <Modal :show="confirmIssue" title="Émettre le document ?" @close="confirmIssue = false">
        <p class="text-sm text-slate-600">
            Le document recevra son numéro définitif et ne pourra <strong>plus jamais être modifié ni supprimé</strong>.
            Une erreur se corrigera par une note de crédit.
        </p>
        <p class="mt-3 text-2xl font-bold">{{ money(totals.gross) }}</p>
        <div class="mt-6 flex justify-end gap-2">
            <button type="button" class="btn-secondary" @click="confirmIssue = false">Retour</button>
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save('issue')"><Stamp class="h-4 w-4" /> Émettre</button>
        </div>
    </Modal>
</template>
