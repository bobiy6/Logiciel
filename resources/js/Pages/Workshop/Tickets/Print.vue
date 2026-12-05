<script setup>
import { onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import { formatDateTime } from '../../../Composables/useAuth';
import { date, money } from '../../../Composables/format';

const props = defineProps({ ticket: Object, store: Object, organization: String, portalUrl: String, signature: String, terms: String, warrantyDays: Number, checklistStates: Object, unlockTypes: Object });
const qr = ref(null);
const qrSmall = ref(null);
onMounted(async () => {
    if (props.portalUrl) {
        qr.value = await QRCode.toDataURL(props.portalUrl, { margin: 0, width: 220 });
        qrSmall.value = qr.value;
    }
    if (new URLSearchParams(window.location.search).has('auto')) setTimeout(() => window.print(), 400);
});
const t = props.ticket;
const printNow = () => window.print();
const closeWindow = () => window.close();
const customerName = t.customer.display_name;
</script>

<template>
    <Head :title="`Bon de dépôt ${ticket.number}`" />
    <div class="min-h-screen bg-slate-200 py-8 print:bg-white print:py-0">
        <div class="mx-auto mb-4 flex max-w-[210mm] justify-end gap-2 px-4 print:hidden">
            <button type="button" class="btn-secondary" @click="closeWindow">Fermer</button>
            <button type="button" class="btn-primary" @click="printNow">Imprimer</button>
        </div>
        <article class="mx-auto max-w-[210mm] bg-white p-[12mm] text-[12px] leading-snug text-slate-900 shadow-lg print:max-w-none print:p-0 print:shadow-none">
            <header class="flex items-start justify-between gap-6 border-b-2 border-slate-900 pb-4">
                <div>
                    <div class="text-xl font-bold">{{ store.name }}</div>
                    <div class="text-slate-600">{{ store.legal_name }}<br />{{ store.street }}, {{ store.postal_code }} {{ store.city }}</div>
                    <div class="text-slate-600">{{ [store.phone, store.email, store.website].filter(Boolean).join(' · ') }}</div>
                    <div v-if="store.vat_number" class="text-slate-500">TVA {{ store.vat_number }}</div>
                </div>
                <div class="text-right">
                    <div class="text-xs font-semibold tracking-widest text-slate-500 uppercase">Bon de dépôt</div>
                    <div class="font-mono text-2xl font-bold">{{ ticket.number }}</div>
                    <div class="text-slate-600">{{ formatDateTime(ticket.created_at) }}</div>
                    <div v-if="ticket.is_warranty" class="mt-1 inline-block rounded border border-slate-900 px-2 py-0.5 text-[10px] font-bold uppercase">Retour sous garantie</div>
                </div>
            </header>

            <section class="mt-5 grid grid-cols-2 gap-6">
                <div>
                    <h2 class="mb-1 text-[10px] font-bold tracking-widest text-slate-500 uppercase">Client</h2>
                    <div class="font-semibold">{{ customerName }}</div>
                    <div>{{ ticket.customer.street }}<template v-if="ticket.customer.city">, {{ ticket.customer.postal_code }} {{ ticket.customer.city }}</template></div>
                    <div>{{ [ticket.customer.phone || ticket.customer.mobile, ticket.customer.email].filter(Boolean).join(' · ') }}</div>
                </div>
                <div>
                    <h2 class="mb-1 text-[10px] font-bold tracking-widest text-slate-500 uppercase">Appareil</h2>
                    <div class="font-semibold">{{ ticket.device.label }}</div>
                    <div v-if="ticket.device.serial_number">N° de série : <span class="font-mono">{{ ticket.device.serial_number }}</span></div>
                    <div v-if="ticket.device.imei">IMEI : <span class="font-mono">{{ ticket.device.imei }}</span></div>
                    <div>Code de déverrouillage : {{ ticket.has_unlock_code ? `communiqué (${unlockTypes[ticket.unlock_type]}, conservé chiffré)` : 'non communiqué' }}</div>
                </div>
            </section>

            <section class="mt-5">
                <h2 class="mb-1 text-[10px] font-bold tracking-widest text-slate-500 uppercase">Panne décrite</h2>
                <p class="rounded border border-slate-300 p-2 whitespace-pre-line">{{ ticket.problem }}</p>
                <p v-if="ticket.accessories" class="mt-2"><strong>Accessoires laissés :</strong> {{ ticket.accessories }}</p>
            </section>

            <section v-if="ticket.checklist?.length" class="mt-5">
                <h2 class="mb-1 text-[10px] font-bold tracking-widest text-slate-500 uppercase">État constaté au dépôt</h2>
                <div class="grid grid-cols-2 gap-x-6">
                    <div v-for="(item, i) in ticket.checklist" :key="i" class="flex justify-between gap-2 border-b border-dotted border-slate-300 py-0.5">
                        <span>{{ item.label }}<span v-if="item.note" class="text-slate-600"> — {{ item.note }}</span></span>
                        <strong :class="item.state === 'ko' ? 'text-red-700' : ''">{{ checklistStates[item.state] }}</strong>
                    </div>
                </div>
            </section>

            <section class="mt-5 grid grid-cols-3 gap-4 rounded border border-slate-300 p-3">
                <div><div class="text-[10px] text-slate-500 uppercase">Prix estimé TTC</div><div class="text-base font-bold">{{ money(ticket.estimated_price) }}</div></div>
                <div><div class="text-[10px] text-slate-500 uppercase">Acompte versé</div><div class="text-base font-bold">{{ money(ticket.deposit_amount) }}</div></div>
                <div><div class="text-[10px] text-slate-500 uppercase">Date prévue</div><div class="text-base font-bold">{{ date(ticket.due_at) }}</div></div>
            </section>

            <section class="mt-5 grid grid-cols-[1fr_auto] gap-6">
                <div>
                    <h2 class="mb-1 text-[10px] font-bold tracking-widest text-slate-500 uppercase">Conditions</h2>
                    <p class="text-[10.5px] whitespace-pre-line text-slate-700">{{ terms }}</p>
                    <p v-if="warrantyDays" class="mt-1 text-[10.5px] text-slate-700">Les réparations sont garanties {{ warrantyDays }} jours à compter de la restitution (pièces et main-d'œuvre, hors casse et oxydation).</p>
                    <div class="mt-4">
                        <div class="text-[10px] text-slate-500 uppercase">Signature du client</div>
                        <img v-if="signature" :src="signature" alt="Signature" class="h-20" />
                        <div v-else class="h-20 border-b border-slate-400" />
                    </div>
                </div>
                <div v-if="qr" class="text-center">
                    <img :src="qr" alt="QR code de suivi" class="h-32 w-32" />
                    <div class="mt-1 max-w-[8rem] text-[10px] text-slate-600">Suivez votre réparation en ligne en scannant ce code</div>
                </div>
            </section>

            <!-- Étiquette à découper et coller sur l'appareil -->
            <div class="mt-8 border-t-2 border-dashed border-slate-400 pt-4">
                <div class="mb-2 text-center text-[9px] tracking-widest text-slate-400 uppercase">✂ Étiquette atelier — à fixer sur l'appareil</div>
                <div class="mx-auto flex w-[90mm] items-center gap-3 rounded border border-slate-900 p-2">
                    <img v-if="qrSmall" :src="qrSmall" alt="" class="h-16 w-16" />
                    <div class="min-w-0">
                        <div class="font-mono text-base font-bold">{{ ticket.number }}</div>
                        <div class="truncate font-semibold">{{ customerName }}</div>
                        <div class="truncate">{{ ticket.device.label }}</div>
                        <div class="text-[10px]">Dépôt {{ date(ticket.created_at) }} · Prévu {{ date(ticket.due_at) }}</div>
                    </div>
                </div>
            </div>
        </article>
    </div>
</template>

<style>
@page { size: A4; margin: 12mm; }
</style>
