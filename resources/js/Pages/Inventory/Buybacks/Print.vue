<script setup>
import { Head } from '@inertiajs/vue3';
import { formatDateTime } from '../../../Composables/useAuth';
import { money } from '../../../Composables/format';

defineProps({ buyback: Object, store: Object, conditions: Object, paymentMethods: Object, terms: String, registerName: String });
const printNow = () => window.print();
const closeWindow = () => window.close();
</script>

<template>
    <Head :title="`Fiche de rachat ${buyback.number}`" />
    <div class="min-h-screen bg-slate-200 py-8 print:bg-white print:py-0">
        <div class="mx-auto mb-4 flex max-w-[210mm] justify-end gap-2 px-4 print:hidden">
            <button type="button" class="btn-secondary" @click="closeWindow">Fermer</button>
            <button type="button" class="btn-primary" @click="printNow">Imprimer</button>
        </div>
        <article class="mx-auto max-w-[210mm] bg-white p-[14mm] text-[12px] leading-snug text-slate-900 shadow-lg print:max-w-none print:p-0 print:shadow-none">
            <header class="flex items-start justify-between gap-6 border-b-2 border-slate-900 pb-4">
                <div>
                    <div class="text-xl font-bold">{{ store.name }}</div>
                    <div class="text-slate-600">{{ store.legal_name }}<br />{{ store.street }}, {{ store.postal_code }} {{ store.city }}</div>
                    <div class="text-slate-600">{{ [store.phone, store.email].filter(Boolean).join(' · ') }}</div>
                    <div v-if="store.vat_number" class="text-slate-500">TVA {{ store.vat_number }}</div>
                </div>
                <div class="text-right">
                    <div class="text-xs font-semibold tracking-widest text-slate-500 uppercase">Fiche de rachat</div>
                    <div class="font-mono text-2xl font-bold">{{ buyback.number }}</div>
                    <div class="text-slate-600">{{ formatDateTime(buyback.purchased_at) }}</div>
                    <div class="text-[10px] text-slate-500">{{ registerName }}</div>
                </div>
            </header>

            <section class="mt-6 grid grid-cols-2 gap-6">
                <div>
                    <h2 class="mb-1 text-[10px] font-bold tracking-widest text-slate-500 uppercase">Vendeur</h2>
                    <div class="font-semibold">{{ buyback.seller_name }}</div>
                    <div>{{ buyback.seller_address }}</div>
                    <div class="mt-1">{{ buyback.id_type }} n° <span class="font-mono">{{ buyback.id_number_masked }}</span></div>
                </div>
                <div>
                    <h2 class="mb-1 text-[10px] font-bold tracking-widest text-slate-500 uppercase">Objet racheté</h2>
                    <div class="font-semibold">{{ [buyback.brand, buyback.model].filter(Boolean).join(' ') || buyback.description }}</div>
                    <div>{{ buyback.description }}</div>
                    <div v-if="buyback.serial_number">N° de série : <span class="font-mono">{{ buyback.serial_number }}</span></div>
                    <div v-if="buyback.imei">IMEI : <span class="font-mono">{{ buyback.imei }}</span></div>
                    <div>État : {{ conditions[buyback.condition] }}<span v-if="buyback.accessories"> — accessoires : {{ buyback.accessories }}</span></div>
                </div>
            </section>

            <section class="mt-6 flex items-center justify-between rounded border-2 border-slate-900 p-4">
                <div><div class="text-[10px] text-slate-500 uppercase">Prix payé</div><div class="text-2xl font-bold">{{ money(buyback.purchase_price) }}</div></div>
                <div class="text-right"><div class="text-[10px] text-slate-500 uppercase">Paiement</div><div class="font-semibold">{{ paymentMethods[buyback.payment_method] ?? buyback.payment_method }}</div></div>
            </section>

            <section class="mt-6 text-[11px] text-slate-700">
                <p v-if="terms" class="mb-2 whitespace-pre-line">{{ terms }}</p>
                <p>Le vendeur certifie être le propriétaire légitime de l'objet décrit ci-dessus, que celui-ci n'est ni volé, ni gagé, ni loué, et qu'il le cède définitivement au prix indiqué, qu'il reconnaît avoir reçu.</p>
            </section>

            <section class="mt-8 grid grid-cols-2 gap-6">
                <div>
                    <div class="text-[10px] font-bold tracking-widest text-slate-500 uppercase">Signature du vendeur</div>
                    <img v-if="buyback.has_signature" :src="route('buybacks.file', [buyback.id, 'signature'])" alt="Signature du vendeur" class="mt-1 h-24" />
                    <div v-else class="mt-1 h-24 border-b border-slate-400" />
                </div>
                <div>
                    <div class="text-[10px] font-bold tracking-widest text-slate-500 uppercase">Pour le magasin</div>
                    <div class="mt-1 h-24 border-b border-slate-400" />
                </div>
            </section>
        </article>
    </div>
</template>
