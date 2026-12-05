<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Camera, HandCoins, X } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import FormSection from '../../../Components/FormSection.vue';
import SignaturePad from '../../../Components/SignaturePad.vue';
import { api } from '../../../Composables/api';
import { money } from '../../../Composables/format';

const props = defineProps({ idTypes: Object, conditions: Object, deviceTypes: Object, paymentMethods: Object, cashLimit: [String, Number, null], terms: String, registerName: String });
const form = useForm({
    customer_id: null, seller_name: '', seller_address: '', seller_birth_date: '',
    id_type: Object.keys(props.idTypes)[0], id_number: '', id_expires_at: '', id_photo: null,
    device_type: 'smartphone', brand: '', model: '', serial_number: '', imei: '', description: '', condition: 'good', accessories: '',
    purchase_price: '', resale_price: '', payment_method: Object.keys(props.paymentMethods).includes('transfer') ? 'transfer' : Object.keys(props.paymentMethods)[0],
    signature: null, terms: false, notes: '',
});

// Vendeur déjà client : nom et adresse repris de sa fiche.
const customer = ref(null);
const q = ref('');
const results = ref([]);
let t;
watch(q, (v) => {
    clearTimeout(t);
    if (v.trim().length < 2) return (results.value = []);
    t = setTimeout(async () => (results.value = await api(route('customers.lookup', { q: v }))), 250);
});
function pickCustomer(c) {
    customer.value = c;
    form.customer_id = c.id;
    form.seller_name = '';
    form.seller_address = '';
    q.value = '';
    results.value = [];
}
function clearCustomer() {
    customer.value = null;
    form.customer_id = null;
}

const overCash = computed(() => form.payment_method === 'cash' && props.cashLimit && Number(form.purchase_price) > Number(props.cashLimit));
const photoName = computed(() => form.id_photo?.name);
const submit = () => form.post(route('buybacks.store'));
</script>

<template>
    <Head title="Nouveau rachat" />
    <Link :href="route('buybacks.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Rachats</Link>
    <PageHeader title="Rachat d'un appareil d'occasion" :subtitle="`Inscription au ${registerName.toLowerCase()}. L'appareil entre en stock, revendu sous le régime de la marge.`" :icon="HandCoins" />

    <form @submit.prevent="submit">
        <FormSection title="Vendeur" description="Identité obligatoire : vérifiez la pièce d'identité originale.">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <div v-if="customer" class="flex items-center justify-between rounded-lg bg-brand-50 px-3 py-2 text-sm ring-1 ring-brand-200">
                        <span><strong>{{ customer.display_name }}</strong> <span class="text-slate-500">{{ [customer.phone, customer.city].filter(Boolean).join(' · ') }}</span></span>
                        <button type="button" class="btn-icon" aria-label="Retirer le client" @click="clearCustomer"><X class="h-4 w-4" /></button>
                    </div>
                    <div v-else class="relative">
                        <label class="label" for="b-cust">Client existant (facultatif)</label>
                        <input id="b-cust" v-model="q" type="search" class="input" placeholder="Rechercher par nom, téléphone, e-mail…" autocomplete="off" />
                        <ul v-if="results.length" class="absolute z-10 mt-1 w-full overflow-hidden rounded-lg bg-white shadow-lg ring-1 ring-slate-200">
                            <li v-for="c in results" :key="c.id"><button type="button" class="w-full px-3 py-2 text-left text-sm hover:bg-slate-50" @click="pickCustomer(c)">{{ c.display_name }} <span class="text-slate-500">{{ c.phone }}</span></button></li>
                        </ul>
                    </div>
                </div>
                <template v-if="!customer">
                    <div><label class="label" for="b-name">Nom et prénom</label><input id="b-name" v-model="form.seller_name" class="input" /><p v-if="form.errors.seller_name" class="mt-1 text-sm text-red-600">{{ form.errors.seller_name }}</p></div>
                    <div><label class="label" for="b-addr">Adresse complète</label><input id="b-addr" v-model="form.seller_address" class="input" /><p v-if="form.errors.seller_address" class="mt-1 text-sm text-red-600">{{ form.errors.seller_address }}</p></div>
                </template>
                <div><label class="label" for="b-birth">Date de naissance</label><input id="b-birth" v-model="form.seller_birth_date" type="date" class="input" /><p v-if="form.errors.seller_birth_date" class="mt-1 text-sm text-red-600">{{ form.errors.seller_birth_date }}</p></div>
            </div>
        </FormSection>

        <FormSection title="Pièce d'identité" description="Le numéro est chiffré en base et masqué à l'écran ; chaque consultation est journalisée.">
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="b-idt">Type</label><select id="b-idt" v-model="form.id_type" class="input"><option v-for="(l, k) in idTypes" :key="k" :value="k">{{ l }}</option></select></div>
                <div><label class="label" for="b-idn">Numéro</label><input id="b-idn" v-model="form.id_number" class="input" autocomplete="off" /><p v-if="form.errors.id_number" class="mt-1 text-sm text-red-600">{{ form.errors.id_number }}</p></div>
                <div><label class="label" for="b-ide">Valable jusqu'au</label><input id="b-ide" v-model="form.id_expires_at" type="date" class="input" /><p v-if="form.errors.id_expires_at" class="mt-1 text-sm text-red-600">{{ form.errors.id_expires_at }}</p></div>
                <label class="flex cursor-pointer items-center gap-3 rounded-lg border border-dashed border-slate-300 px-4 py-3 text-sm text-slate-600 hover:border-brand-400 sm:col-span-3">
                    <Camera class="h-5 w-5 text-brand-500" />
                    <span>{{ photoName || 'Photo de la pièce d\'identité (facultatif, conservée de façon privée)' }}</span>
                    <input type="file" accept="image/*" capture="environment" class="sr-only" @change="form.id_photo = $event.target.files[0]" />
                </label>
                <p v-if="form.errors.id_photo" class="text-sm text-red-600 sm:col-span-3">{{ form.errors.id_photo }}</p>
            </div>
        </FormSection>

        <FormSection title="Appareil" description="Le numéro de série ou l'IMEI permet de repérer un appareil déjà racheté.">
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="b-type">Type</label><select id="b-type" v-model="form.device_type" class="input"><option v-for="(l, k) in deviceTypes" :key="k" :value="k">{{ l }}</option></select></div>
                <div><label class="label" for="b-brand">Marque</label><input id="b-brand" v-model="form.brand" class="input" /></div>
                <div><label class="label" for="b-model">Modèle</label><input id="b-model" v-model="form.model" class="input" /></div>
                <div><label class="label" for="b-sn">N° de série</label><input id="b-sn" v-model="form.serial_number" class="input font-mono" /></div>
                <div><label class="label" for="b-imei">IMEI</label><input id="b-imei" v-model="form.imei" inputmode="numeric" class="input font-mono" /></div>
                <div><label class="label" for="b-cond">État</label><select id="b-cond" v-model="form.condition" class="input"><option v-for="(l, k) in conditions" :key="k" :value="k">{{ l }}</option></select></div>
                <div class="sm:col-span-2"><label class="label" for="b-desc">Description (capacité, couleur, défauts…)</label><input id="b-desc" v-model="form.description" class="input" /><p v-if="form.errors.description" class="mt-1 text-sm text-red-600">{{ form.errors.description }}</p></div>
                <div><label class="label" for="b-acc">Accessoires</label><input id="b-acc" v-model="form.accessories" class="input" placeholder="Chargeur, boîte…" /></div>
            </div>
        </FormSection>

        <FormSection title="Prix et paiement" description="Revente sous le régime de la marge : la TVA ne porte que sur la différence entre prix de vente et prix d'achat.">
            <div class="grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="b-price">Prix payé au vendeur</label><input id="b-price" v-model="form.purchase_price" inputmode="decimal" class="input" /><p v-if="form.errors.purchase_price" class="mt-1 text-sm text-red-600">{{ form.errors.purchase_price }}</p></div>
                <div><label class="label" for="b-pay">Paiement</label><select id="b-pay" v-model="form.payment_method" class="input"><option v-for="(l, k) in paymentMethods" :key="k" :value="k">{{ l }}</option></select><p v-if="form.errors.payment_method" class="mt-1 text-sm text-red-600">{{ form.errors.payment_method }}</p></div>
                <div><label class="label" for="b-resale">Prix de revente TVAC (facultatif)</label><input id="b-resale" v-model="form.resale_price" inputmode="decimal" class="input" /></div>
                <p v-if="overCash" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 ring-1 ring-amber-200 sm:col-span-3">Paiement en espèces limité à {{ money(cashLimit) }} : choisissez un virement.</p>
                <div class="sm:col-span-3"><label class="label" for="b-notes">Note interne</label><input id="b-notes" v-model="form.notes" class="input" /></div>
            </div>
        </FormSection>

        <div class="card mt-2 p-6">
            <p v-if="terms" class="mb-4 rounded-lg bg-slate-50 p-4 text-sm whitespace-pre-line text-slate-700">{{ terms }}</p>
            <label class="mb-4 flex items-start gap-3 text-sm">
                <input v-model="form.terms" type="checkbox" class="mt-0.5 rounded border-slate-300 text-brand-600" />
                <span>Le vendeur atteste être le propriétaire légitime de l'objet, qu'il n'est ni volé ni gagé, et accepte le prix indiqué.</span>
            </label>
            <p v-if="form.errors.terms" class="mb-3 text-sm text-red-600">{{ form.errors.terms }}</p>
            <SignaturePad v-model="form.signature" label="Signature du vendeur" />
            <p v-if="form.errors.signature" class="mt-1 text-sm text-red-600">{{ form.errors.signature }}</p>
        </div>

        <div class="mt-6 flex justify-end gap-2">
            <Link :href="route('buybacks.index')" class="btn-secondary">Annuler</Link>
            <button type="submit" class="btn-primary" :disabled="form.processing || overCash">Inscrire au registre et mettre en stock</button>
        </div>
    </form>
</template>
