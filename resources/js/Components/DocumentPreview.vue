<script setup>
import { computed } from 'vue';
import { money, date } from '../Composables/format';

const props = defineProps({ doc: { type: Object, required: true } });
const s = computed(() => props.doc.seller);
const b = computed(() => props.doc.buyer);
const gross = computed(() => props.doc.price_mode === 'gross');
const hasDiscount = computed(() => props.doc.lines.some((l) => Number(l.discount_percent) > 0));
const num = (v, d = 2) => new Intl.NumberFormat('fr-BE', { maximumFractionDigits: d }).format(Number(v));
</script>

<template>
    <article class="relative overflow-hidden rounded-xl bg-white p-6 text-sm text-slate-800 shadow-sm ring-1 ring-slate-200 sm:p-10">
        <div v-if="doc.is_draft" class="pointer-events-none absolute inset-0 flex items-center justify-center">
            <span class="-rotate-12 text-7xl font-black tracking-widest text-slate-100 sm:text-8xl">BROUILLON</span>
        </div>
        <div class="relative">
            <header class="flex flex-col justify-between gap-6 sm:flex-row">
                <div>
                    <div class="text-lg font-bold text-slate-900">{{ s.name }}</div>
                    <div>{{ s.legal_name }} {{ s.legal_form }}</div>
                    <div class="text-slate-500">{{ s.street }}, {{ s.postal_code }} {{ s.city }}</div>
                    <div class="text-slate-500">{{ [s.phone, s.email].filter(Boolean).join(' · ') }}</div>
                    <div v-if="s.vat_number" class="text-slate-500">TVA {{ s.vat_number }}</div>
                </div>
                <div class="sm:text-right">
                    <div class="text-2xl font-bold text-brand-700">{{ doc.kind_label }}</div>
                    <div class="font-mono text-base font-semibold">{{ doc.number || 'Brouillon — sans numéro' }}</div>
                    <dl class="mt-2 space-y-0.5 text-slate-600">
                        <div><dt class="inline text-slate-400">Date : </dt><dd class="inline">{{ date(doc.issue_date) }}</dd></div>
                        <div v-if="doc.valid_until"><dt class="inline text-slate-400">Valable jusqu'au : </dt><dd class="inline">{{ date(doc.valid_until) }}</dd></div>
                        <div v-if="doc.supply_date"><dt class="inline text-slate-400">Prestation : </dt><dd class="inline">{{ date(doc.supply_date) }}</dd></div>
                        <div v-if="doc.due_date"><dt class="inline text-slate-400">Échéance : </dt><dd class="inline">{{ date(doc.due_date) }}</dd></div>
                        <div v-if="doc.ticket_number"><dt class="inline text-slate-400">Réparation : </dt><dd class="inline font-mono">{{ doc.ticket_number }}</dd></div>
                    </dl>
                </div>
            </header>

            <div class="mt-6 flex sm:justify-end">
                <div class="w-full rounded-lg p-4 ring-1 ring-slate-200 sm:w-80">
                    <div class="text-[11px] font-semibold tracking-wide text-slate-400 uppercase">{{ doc.kind === 'quote' ? 'Devis pour' : 'Facturé à' }}</div>
                    <div class="font-semibold text-slate-900">{{ b.name }} {{ b.legal_form }}</div>
                    <div v-if="b.contact">À l'attention de {{ b.contact }}</div>
                    <div v-if="b.street">{{ b.street }}</div>
                    <div v-if="b.postal_code || b.city">{{ b.postal_code }} {{ b.city }}</div>
                    <div v-if="b.vat_number">TVA {{ b.vat_number }}</div>
                </div>
            </div>

            <p v-if="doc.kind === 'credit_note' && doc.credited_number" class="mt-6 font-semibold">Note de crédit relative à la facture {{ doc.credited_number }} du {{ date(doc.credited_date) }}.</p>
            <p v-if="doc.title" class="mt-6 text-base font-semibold text-slate-900">{{ doc.title }}</p>
            <p v-if="doc.device" class="text-slate-500">Appareil : {{ doc.device }}</p>

            <ul class="mt-4 divide-y divide-slate-100 border-y border-slate-100 sm:hidden">
                <li v-for="(l, i) in doc.lines" :key="i" class="py-3">
                    <div class="flex justify-between gap-3"><span class="whitespace-pre-line">{{ l.description }}</span><span class="shrink-0 font-medium tabular-nums">{{ money(l.total) }}</span></div>
                    <div class="mt-1 text-xs text-slate-500 tabular-nums">{{ num(l.quantity, 3) }} × {{ money(l.unit_price) }}<template v-if="Number(l.discount_percent)"> · remise {{ num(l.discount_percent) }} %</template> · {{ l.margin ? 'Régime de la marge' : `TVA ${num(l.vat_rate)} %` }}</div>
                </li>
            </ul>
            <div class="mt-4 hidden overflow-x-auto sm:block">
                <table class="min-w-full">
                    <thead class="bg-brand-50 text-left text-[11px] font-semibold tracking-wide text-brand-800 uppercase">
                        <tr>
                            <th class="px-3 py-2">Description</th>
                            <th class="px-3 py-2 text-right">Qté</th>
                            <th class="px-3 py-2 text-right whitespace-nowrap">Prix unit. {{ gross ? 'TVAC' : 'HTVA' }}</th>
                            <th v-if="hasDiscount" class="px-3 py-2 text-right">Remise</th>
                            <th class="px-3 py-2 text-right">TVA</th>
                            <th class="px-3 py-2 text-right whitespace-nowrap">Total {{ gross ? 'TVAC' : 'HTVA' }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="(l, i) in doc.lines" :key="i">
                            <td class="px-3 py-2.5 whitespace-pre-line">{{ l.description }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ num(l.quantity, 3) }}</td>
                            <td class="px-3 py-2.5 text-right tabular-nums">{{ money(l.unit_price) }}</td>
                            <td v-if="hasDiscount" class="px-3 py-2.5 text-right tabular-nums">{{ Number(l.discount_percent) ? num(l.discount_percent) + ' %' : '' }}</td>
                            <td class="px-3 py-2.5 text-right whitespace-nowrap tabular-nums">{{ l.margin ? 'Marge' : `${num(l.vat_rate)} %` }}</td>
                            <td class="px-3 py-2.5 text-right font-medium tabular-nums">{{ money(l.total) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mt-6 grid gap-6 sm:grid-cols-2">
                <div>
                    <table v-if="doc.vat_breakdown.length" class="text-xs text-slate-600">
                        <thead><tr class="text-slate-400"><th class="pr-6 text-left font-medium">Taux</th><th class="pr-6 text-right font-medium">Base HTVA</th><th class="text-right font-medium">TVA</th></tr></thead>
                        <tbody>
                            <tr v-for="r in doc.vat_breakdown" :key="r.rate"><td class="pr-6">{{ num(r.rate) }} %</td><td class="pr-6 text-right tabular-nums">{{ money(r.base) }}</td><td class="text-right tabular-nums">{{ money(r.vat) }}</td></tr>
                        </tbody>
                    </table>
                    <p v-if="doc.has_margin" class="mt-2 text-xs text-slate-500">Biens d'occasion : prix toutes taxes comprises, TVA non mentionnée (régime de la marge).</p>
                    <div v-if="doc.qr" class="mt-4 flex items-center gap-3">
                        <img :src="doc.qr" alt="QR code de paiement" class="h-24 w-24" />
                        <p class="text-xs text-slate-500">Scannez avec votre application bancaire pour payer {{ money(doc.balance) }} par virement.</p>
                    </div>
                </div>
                <dl class="space-y-1 sm:ml-auto sm:w-72">
                    <template v-if="!doc.has_margin">
                        <div class="flex justify-between text-slate-600"><dt>Total HTVA</dt><dd class="tabular-nums">{{ money(doc.total_net) }}</dd></div>
                        <div class="flex justify-between text-slate-600"><dt>TVA</dt><dd class="tabular-nums">{{ money(doc.total_vat) }}</dd></div>
                    </template>
                    <div v-else-if="Number(doc.total_vat)" class="flex justify-between text-slate-600"><dt>Dont TVA (hors occasion)</dt><dd class="tabular-nums">{{ money(doc.total_vat) }}</dd></div>
                    <div class="flex justify-between border-t-2 border-slate-900 pt-2 text-base font-bold text-slate-900"><dt>Total TVAC</dt><dd class="tabular-nums">{{ money(doc.total_gross) }}</dd></div>
                    <template v-if="doc.kind === 'invoice' && !doc.is_draft && (Number(doc.amount_paid) || Number(doc.amount_credited))">
                        <div v-if="Number(doc.amount_paid)" class="flex justify-between text-slate-600"><dt>Déjà payé</dt><dd class="tabular-nums">− {{ money(doc.amount_paid) }}</dd></div>
                        <div v-if="Number(doc.amount_credited)" class="flex justify-between text-slate-600"><dt>Crédité</dt><dd class="tabular-nums">− {{ money(doc.amount_credited) }}</dd></div>
                        <div class="flex justify-between font-semibold"><dt>Reste à payer</dt><dd class="tabular-nums">{{ money(doc.balance) }}</dd></div>
                    </template>
                </dl>
            </div>

            <div v-if="doc.kind === 'invoice' && !doc.is_draft && Number(doc.balance) > 0 && doc.payment_reference" class="mt-6 rounded-lg bg-slate-50 p-3 text-slate-700">
                Paiement par virement{{ s.legal?.iban ? ` sur ${s.legal.iban.value}` : '' }} — communication : <span class="font-mono font-semibold">{{ doc.payment_reference }}</span>
            </div>
            <p v-if="doc.notes" class="mt-6 whitespace-pre-line">{{ doc.notes }}</p>
            <p v-if="doc.footer" class="mt-6 text-xs text-slate-500">{{ doc.footer }}</p>
            <div v-if="doc.mentions?.length" class="mt-3 space-y-1 text-xs text-slate-500">
                <p v-for="(m, i) in doc.mentions" :key="i">{{ m }}</p>
            </div>
        </div>
    </article>
</template>
