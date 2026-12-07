<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { AlertTriangle, ArrowLeft, Eye, FileText, HandCoins, Printer, Tag } from '@lucide/vue';
import PageHeader from '../../../Components/PageHeader.vue';
import Badge from '../../../Components/Badge.vue';
import { useAuth, formatDateTime } from '../../../Composables/useAuth';
import { date, money } from '../../../Composables/format';
import { api } from '../../../Composables/api';
import { buybackStatuses } from '../../../Composables/inventory';

const props = defineProps({ buyback: Object, idTypes: Object, conditions: Object, paymentMethods: Object, previous: Array, canViewIdentity: Boolean, registerName: String });
const { can } = useAuth();
const b = props.buyback;
const identity = ref(null);
const showPhoto = ref(false);
async function reveal() {
    identity.value = await api(route('buybacks.identity', b.id));
}
const notes = useForm({ notes: b.notes ?? '' });
</script>

<template>
    <Head :title="`Rachat ${buyback.number}`" />
    <Link :href="route('buybacks.index')" class="mb-4 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800"><ArrowLeft class="h-4 w-4" /> Rachats</Link>
    <PageHeader :title="`Rachat ${buyback.number}`" :subtitle="`${buyback.label} — ${formatDateTime(buyback.purchased_at)}${buyback.creator ? ' par ' + buyback.creator : ''}`" :icon="HandCoins">
        <a :href="route('labels.print', { buyback: buyback.id })" target="_blank" class="btn-secondary"><Tag class="h-4 w-4" /> Étiquette</a>
        <a :href="route('buybacks.print', buyback.id)" target="_blank" class="btn-primary"><Printer class="h-4 w-4" /> Fiche de rachat</a>
    </PageHeader>

    <div v-if="previous.length" class="mb-6 flex items-start gap-3 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">
        <AlertTriangle class="mt-0.5 h-5 w-5 shrink-0" />
        <div>Cet appareil (même IMEI ou numéro de série) a déjà été racheté :
            <span v-for="(p, i) in previous" :key="p.id"><Link :href="route('buybacks.show', p.id)" class="font-semibold underline">{{ p.number }}</Link> le {{ date(p.date) }} à {{ p.seller }}<span v-if="i < previous.length - 1">, </span></span>.
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="card p-6">
                <div class="mb-4 flex items-center justify-between"><h2 class="card-title">Appareil</h2><Badge :color="buybackStatuses[buyback.status]?.[0]">{{ buybackStatuses[buyback.status]?.[1] }}</Badge></div>
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">Marque et modèle</dt><dd class="font-medium">{{ buyback.label }}</dd></div>
                    <div><dt class="text-slate-500">État</dt><dd>{{ conditions[buyback.condition] }}</dd></div>
                    <div><dt class="text-slate-500">N° de série</dt><dd class="font-mono">{{ buyback.serial_number || '—' }}</dd></div>
                    <div><dt class="text-slate-500">IMEI</dt><dd class="font-mono">{{ buyback.imei || '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-slate-500">Description</dt><dd>{{ buyback.description }}</dd></div>
                    <div v-if="buyback.accessories" class="sm:col-span-2"><dt class="text-slate-500">Accessoires</dt><dd>{{ buyback.accessories }}</dd></div>
                </dl>
            </div>

            <div class="card p-6">
                <h2 class="card-title mb-4">Vendeur</h2>
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-slate-500">Nom</dt><dd class="font-medium"><Link v-if="buyback.customer_id" :href="route('customers.show', buyback.customer_id)" class="link">{{ buyback.seller_name }}</Link><span v-else>{{ buyback.seller_name }}</span></dd></div>
                    <div><dt class="text-slate-500">Adresse</dt><dd>{{ buyback.seller_address || '—' }}</dd></div>
                    <div><dt class="text-slate-500">Pièce d'identité</dt><dd>{{ idTypes[buyback.id_type] ?? buyback.id_type }}<span v-if="buyback.id_expires_at" class="text-slate-500"> — valable jusqu'au {{ date(buyback.id_expires_at) }}</span></dd></div>
                    <div>
                        <dt class="text-slate-500">Numéro et date de naissance</dt>
                        <dd v-if="identity" class="font-mono">{{ identity.id_number }}<span v-if="identity.seller_birth_date" class="font-sans text-slate-600"> · né(e) le {{ date(identity.seller_birth_date) }}</span></dd>
                        <dd v-else-if="canViewIdentity"><button type="button" class="link inline-flex items-center gap-1" @click="reveal"><Eye class="h-4 w-4" /> Afficher (consultation journalisée)</button></dd>
                        <dd v-else class="text-slate-400">Masqué</dd>
                    </div>
                </dl>
                <div v-if="buyback.has_id_photo && canViewIdentity" class="mt-4">
                    <button v-if="!showPhoto" type="button" class="btn-secondary" @click="showPhoto = true"><Eye class="h-4 w-4" /> Voir la photo de la pièce</button>
                    <img v-else :src="route('buybacks.file', [buyback.id, 'id'])" alt="Pièce d'identité" class="max-h-72 rounded-lg ring-1 ring-slate-200" />
                </div>
                <div v-if="buyback.has_signature" class="mt-4 border-t border-slate-100 pt-4">
                    <div class="mb-1 text-sm text-slate-500">Signature du vendeur</div>
                    <img :src="route('buybacks.file', [buyback.id, 'signature'])" alt="Signature du vendeur" class="paper h-24 rounded-lg bg-white ring-1 ring-slate-200" />
                </div>
            </div>
        </div>

        <aside class="space-y-6">
            <div class="card p-5 text-sm">
                <h2 class="card-title mb-3">Prix</h2>
                <dl class="space-y-2">
                    <div class="flex justify-between"><dt class="text-slate-500">Payé au vendeur</dt><dd class="font-semibold">{{ money(buyback.purchase_price) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-slate-500">Paiement</dt><dd>{{ paymentMethods[buyback.payment_method] ?? buyback.payment_method }}</dd></div>
                    <div v-if="buyback.product" class="flex justify-between"><dt class="text-slate-500">Prix de revente</dt><dd class="font-semibold">{{ Number(buyback.product.price) ? money(buyback.product.price) : 'à définir' }}</dd></div>
                    <div v-if="buyback.product && Number(buyback.product.price)" class="flex justify-between"><dt class="text-slate-500">Marge brute TVAC</dt><dd class="text-emerald-700">{{ money(buyback.product.price - buyback.purchase_price) }}</dd></div>
                </dl>
                <p class="mt-3 text-xs text-slate-500">Revente sous le régime de la marge : la TVA est due uniquement sur la marge et n'apparaît pas sur la facture.</p>
            </div>
            <div class="card p-5 text-sm">
                <h2 class="card-title mb-3">Stock</h2>
                <div v-if="buyback.product" class="space-y-2">
                    <Link :href="route('stock.show', buyback.product.id)" class="link block">{{ buyback.product.sku }}</Link>
                    <div v-if="buyback.sold_invoice" class="flex items-center gap-2"><FileText class="h-4 w-4 text-slate-400" /> Vendu le {{ date(buyback.sold_at) }} — <Link :href="route('invoices.show', buyback.sold_invoice.id)" class="link">{{ buyback.sold_invoice.number }}</Link></div>
                    <p v-else class="text-slate-500">En vente. Ajoutez l'article « {{ buyback.product.sku }} » à une facture pour le vendre.</p>
                </div>
            </div>
            <div class="card p-5 text-sm">
                <h2 class="card-title mb-3">Note interne</h2>
                <textarea v-model="notes.notes" rows="3" class="input" :disabled="!can('buybacks.create')" />
                <button v-if="can('buybacks.create')" type="button" class="btn-secondary mt-2" :disabled="notes.processing || !notes.isDirty" @click="notes.put(route('buybacks.notes', buyback.id), { preserveScroll: true })">Enregistrer</button>
                <p class="mt-3 text-xs text-slate-500">Les informations du {{ registerName.toLowerCase() }} ne peuvent plus être modifiées ni supprimées.</p>
            </div>
        </aside>
    </div>
</template>
