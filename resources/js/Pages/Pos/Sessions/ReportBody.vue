<script setup>
import { money } from '../../../Composables/format';

/** Détail d'un rapport X / Z (écran et impression). */
defineProps({ report: Object, compact: Boolean });
</script>

<template>
    <div :class="compact ? 'space-y-3 text-[11px]' : 'grid gap-6 md:grid-cols-2'">
        <section>
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">Activité</h3>
            <dl class="space-y-1 text-sm" :class="compact ? 'text-[11px]' : ''">
                <div class="flex justify-between"><dt>Ventes ({{ report.sales_count }})</dt><dd class="tabular-nums">{{ money(report.sales_gross) }}</dd></div>
                <div class="flex justify-between"><dt>Remboursements ({{ report.refunds_count }})</dt><dd class="tabular-nums">{{ money(report.refunds_gross) }}</dd></div>
                <div class="flex justify-between"><dt>Factures encaissées ({{ report.invoice_payments_count }})</dt><dd class="tabular-nums">{{ money(report.invoice_payments_total) }}</dd></div>
                <div class="flex justify-between border-t border-slate-200 pt-1 font-semibold"><dt>Total encaissé</dt><dd class="tabular-nums">{{ money(report.total) }}</dd></div>
                <div v-if="report.first_number" class="pt-1 text-xs text-slate-500">Tickets {{ report.first_number }} → {{ report.last_number }}</div>
            </dl>
        </section>
        <section>
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">Par moyen de paiement</h3>
            <dl class="space-y-1 text-sm" :class="compact ? 'text-[11px]' : ''">
                <div v-for="m in report.methods" :key="m.method" class="flex justify-between"><dt>{{ m.label }} ({{ m.count }})</dt><dd class="tabular-nums">{{ money(m.amount) }}</dd></div>
                <div v-if="!report.methods.length" class="text-slate-500">Aucun encaissement.</div>
            </dl>
        </section>
        <section>
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">TVA (tickets)</h3>
            <table class="w-full text-sm" :class="compact ? 'text-[11px]' : ''">
                <thead class="text-xs text-slate-500"><tr><th class="text-left font-normal">Taux</th><th class="text-right font-normal">Base</th><th class="text-right font-normal">TVA</th><th class="text-right font-normal">TVAC</th></tr></thead>
                <tbody><tr v-for="v in report.vat" :key="(v.margin ? 'm' : '') + v.rate"><td>{{ v.margin ? 'Marge ' : '' }}{{ Number(v.rate) }} %</td><td class="text-right tabular-nums">{{ money(v.base) }}</td><td class="text-right tabular-nums">{{ money(v.vat) }}</td><td class="text-right tabular-nums">{{ money(v.total) }}</td></tr></tbody>
            </table>
        </section>
        <section>
            <h3 class="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">Espèces</h3>
            <dl class="space-y-1 text-sm" :class="compact ? 'text-[11px]' : ''">
                <div class="flex justify-between"><dt>Fond de caisse</dt><dd class="tabular-nums">{{ money(report.opening_float) }}</dd></div>
                <div class="flex justify-between"><dt>Encaissements espèces</dt><dd class="tabular-nums">{{ money(report.cash_sales) }}</dd></div>
                <div class="flex justify-between"><dt>Entrées</dt><dd class="tabular-nums">+ {{ money(report.cash_in) }}</dd></div>
                <div class="flex justify-between"><dt>Sorties</dt><dd class="tabular-nums">− {{ money(report.cash_out) }}</dd></div>
                <div class="flex justify-between border-t border-slate-200 pt-1 font-semibold"><dt>Espèces attendues</dt><dd class="tabular-nums">{{ money(report.expected_cash) }}</dd></div>
            </dl>
        </section>
    </div>
</template>
