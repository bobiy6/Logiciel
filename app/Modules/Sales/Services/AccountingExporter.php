<?php

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Support\SalesSettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Données comptables d'une période : rapport TVA, journal des ventes, paiements, FEC.
 * Les notes de crédit sont comptées en négatif.
 */
class AccountingExporter
{
    /** @param  list<int>  $storeIds */
    public function __construct(
        private readonly CarbonInterface $from,
        private readonly CarbonInterface $to,
        private readonly array $storeIds,
    ) {}

    public function documents(): Collection
    {
        return Invoice::issued()->whereIn('store_id', $this->storeIds)
            ->whereBetween('issue_date', [$this->from->toDateString(), $this->to->toDateString()])
            ->with(['lines', 'store', 'customer'])
            ->orderBy('issue_date')->orderBy('type')->orderBy('sequence')->get();
    }

    public function payments(): Collection
    {
        return Payment::whereIn('store_id', $this->storeIds)
            ->whereBetween('paid_on', [$this->from->toDateString(), $this->to->toDateString()])
            ->with(['invoice:id,number,type', 'customer'])
            ->orderBy('paid_on')->orderBy('id')->get();
    }

    private static function sign(Invoice $doc): int
    {
        return $doc->isCreditNote() ? -1 : 1;
    }

    /** Synthèse TVA par taux et par régime, chiffre d'affaires, encaissements. */
    public function summary(): array
    {
        $docs = $this->documents();
        $rates = [];
        foreach ($docs as $doc) {
            foreach ($doc->vat_breakdown ?? [] as $row) {
                $regime = ! empty($row['margin']) ? 'margin' : $doc->vat_regime;
                $key = match ($regime) {
                    'normal' => $row['rate'],
                    'margin' => 'margin '.$row['rate'],
                    default => $regime,
                };
                $rates[$key] ??= ['key' => $key, 'rate' => $row['rate'], 'regime' => $regime, 'base' => 0.0, 'vat' => 0.0];
                $rates[$key]['base'] += self::sign($doc) * (float) $row['base'];
                $rates[$key]['vat'] += self::sign($doc) * (float) $row['vat'];
            }
        }
        krsort($rates);

        $invoices = $docs->where('type', 'invoice');
        $credits = $docs->where('type', 'credit_note');
        $payments = $this->payments();

        return [
            'counts' => ['invoices' => $invoices->count(), 'credit_notes' => $credits->count()],
            'totals' => [
                'net' => round($invoices->sum(fn ($d) => (float) $d->total_net) - $credits->sum(fn ($d) => (float) $d->total_net), 2),
                'vat' => round($invoices->sum(fn ($d) => (float) $d->total_vat) - $credits->sum(fn ($d) => (float) $d->total_vat), 2),
                'gross' => round($invoices->sum(fn ($d) => (float) $d->total_gross) - $credits->sum(fn ($d) => (float) $d->total_gross), 2),
            ],
            'vat' => array_values(array_map(fn ($r) => ['base' => round($r['base'], 2), 'vat' => round($r['vat'], 2)] + $r, $rates)),
            'payments' => $payments->groupBy('method')->map(fn ($g, $m) => [
                'method' => $m,
                'count' => $g->count(),
                'amount' => round($g->sum(fn ($p) => ($p->invoice?->type === 'credit_note' ? -1 : 1) * (float) $p->amount), 2),
            ])->values()->all(),
        ];
    }

    /** Journal des ventes (CSV, séparateur « ; », compatible Excel). */
    public function salesJournalCsv(): string
    {
        $rows = [['Type', 'Numéro', 'Date', 'Date de prestation', 'Échéance', 'Magasin', 'Client', 'N° TVA client', 'Régime TVA', 'HTVA', 'TVA', 'TVAC', 'Payé', 'Solde', 'Statut', 'Facture créditée']];
        foreach ($this->documents() as $doc) {
            $s = self::sign($doc);
            $rows[] = [
                Invoice::TYPES[$doc->type], $doc->number, $doc->issue_date->format('d/m/Y'), $doc->supply_date?->format('d/m/Y'),
                $doc->due_date?->format('d/m/Y'), $doc->store->code, $doc->buyer['name'] ?? '', $doc->buyer['vat_number'] ?? '', $doc->vat_regime,
                self::fr($s * $doc->total_net), self::fr($s * $doc->total_vat), self::fr($s * $doc->total_gross),
                self::fr($doc->amount_paid), self::fr($doc->balance()), Invoice::PAYMENT_STATUSES[$doc->payment_status] ?? $doc->payment_status,
                $doc->creditedInvoice?->number,
            ];
        }

        return self::csv($rows);
    }

    public function linesCsv(): string
    {
        $rows = [['Document', 'Date', 'Client', 'Description', 'Type', 'Quantité', 'Prix unitaire', 'Remise %', 'Taux TVA', 'HTVA', 'TVA']];
        foreach ($this->documents() as $doc) {
            $s = self::sign($doc);
            foreach ($doc->lines as $line) {
                $rows[] = [$doc->number, $doc->issue_date->format('d/m/Y'), $doc->buyer['name'] ?? '', $line->description,
                    $line->product_type === 'service' ? 'Service' : 'Marchandise', self::fr($line->quantity, 3), self::fr($line->unit_price, 4),
                    self::fr($line->discount_percent), self::fr($line->vat_rate), self::fr($s * $line->net_amount), self::fr($s * $line->vat_amount)];
            }
        }

        return self::csv($rows);
    }

    public function paymentsCsv(): string
    {
        $rows = [['Date', 'Document', 'Client', 'Moyen', 'Montant', 'Référence']];
        foreach ($this->payments() as $p) {
            $refund = $p->invoice?->type === 'credit_note';
            $rows[] = [$p->paid_on->format('d/m/Y'), $p->invoice?->number, $p->customer?->display_name, $p->method,
                self::fr(($refund ? -1 : 1) * (float) $p->amount), $p->reference];
        }

        return self::csv($rows);
    }

    /**
     * Fichier des écritures comptables (FEC, format de l'article A47 A-1 du LPF) :
     * 18 colonnes séparées par « | », dates AAAAMMJJ, montants avec virgule.
     */
    public function fec(): string
    {
        $lines = [implode('|', ['JournalCode', 'JournalLib', 'EcritureNum', 'EcritureDate', 'CompteNum', 'CompteLib', 'CompAuxNum', 'CompAuxLib', 'PieceRef', 'PieceDate', 'EcritureLib', 'Debit', 'Credit', 'EcritureLet', 'DateLet', 'ValidDate', 'Montantdevise', 'Idevise'])];
        $entry = fn (array $acc, string $journalLib, string $num, string $date, string $account, string $accountLabel, string $aux, string $auxLabel, string $ref, string $label, float $debit, float $credit, string $valid) => implode('|', array_map(
            fn ($v) => str_replace(['|', "\n", "\r"], ' ', (string) $v),
            [$acc['journal'], $journalLib, $num, $date, $account, $accountLabel, $aux, $auxLabel, $ref, $date, $label, self::fr($debit), self::fr($credit), '', '', $valid, '', '']
        ));

        foreach ($this->documents() as $doc) {
            $accounts = SalesSettings::accounts($doc->store->country());
            $acc = ['journal' => $accounts['journal_sales']];
            $credit = $doc->isCreditNote();
            $date = $doc->issue_date->format('Ymd');
            $valid = $doc->issued_at->format('Ymd');
            $aux = 'C'.str_pad((string) $doc->customer_id, 6, '0', STR_PAD_LEFT);
            $name = $doc->buyer['name'] ?? '';
            $label = ($credit ? 'Note de crédit ' : 'Facture ').$doc->number.' '.$name;
            $dc = fn (float $amount, bool $isDebit) => ($isDebit xor $credit) ? [$amount, 0.0] : [0.0, $amount];

            [$d, $c] = $dc((float) $doc->total_gross, true);
            $lines[] = $entry($acc, 'Ventes', $doc->number, $date, $accounts['customers'], 'Clients', $aux, $name, $doc->number, $label, $d, $c, $valid);

            foreach ($doc->lines->groupBy('product_type') as $type => $group) {
                $net = round($group->sum(fn ($l) => (float) $l->net_amount), 2);
                if ($net == 0.0) {
                    continue;
                }
                $account = $type === 'service' ? $accounts['sales_services'] : $accounts['sales_goods'];
                [$d, $c] = $dc(abs($net), $net < 0);
                $lines[] = $entry($acc, 'Ventes', $doc->number, $date, $account, $type === 'service' ? 'Prestations de services' : 'Ventes de marchandises', '', '', $doc->number, $label, $d, $c, $valid);
            }

            foreach ($doc->vat_breakdown ?? [] as $row) {
                if ((float) $row['vat'] == 0.0) {
                    continue;
                }
                [$d, $c] = $dc(abs((float) $row['vat']), (float) $row['vat'] < 0);
                $lines[] = $entry($acc, 'Ventes', $doc->number, $date, $accounts['vat_collected'], 'TVA collectée '.$row['rate'].' %'.(! empty($row['margin']) ? ' (marge)' : ''), '', '', $doc->number, $label, $d, $c, $valid);
            }
        }

        foreach ($this->payments() as $p) {
            $p->loadMissing('store');
            $accounts = SalesSettings::accounts($p->store->country());
            $acc = ['journal' => $accounts['journal_bank']];
            $refund = $p->invoice?->type === 'credit_note';
            $date = $p->paid_on->format('Ymd');
            $num = 'P'.$p->id;
            $aux = 'C'.str_pad((string) $p->customer_id, 6, '0', STR_PAD_LEFT);
            $name = $p->customer?->display_name ?? '';
            $label = ($refund ? 'Remboursement ' : 'Règlement ').$p->invoice?->number;
            $account = $accounts[match ($p->method) {
                'cash' => 'cash', 'card' => 'card', 'transfer', 'check' => 'bank', default => 'other'
            }];
            $amount = (float) $p->amount;

            $lines[] = $entry($acc, 'Trésorerie', $num, $date, $account, 'Trésorerie '.$p->method, '', '', $p->invoice?->number ?? $num, $label, $refund ? 0 : $amount, $refund ? $amount : 0, $date);
            $lines[] = $entry($acc, 'Trésorerie', $num, $date, $accounts['customers'], 'Clients', $aux, $name, $p->invoice?->number ?? $num, $label, $refund ? $amount : 0, $refund ? 0 : $amount, $date);
        }

        return implode("\r\n", $lines)."\r\n";
    }

    private static function fr(mixed $value, int $decimals = 2): string
    {
        return number_format((float) $value, $decimals, ',', '');
    }

    private static function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($out, $row, ';', '"', '');
        }
        rewind($out);

        return stream_get_contents($out);
    }
}
