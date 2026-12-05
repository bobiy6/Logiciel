<?php

namespace App\Modules\Loyalty\Listeners;

use App\Modules\Loyalty\Models\PointTransaction;
use App\Modules\Loyalty\Services\PointsService;
use App\Modules\Pos\Events\PosSaleCompleted;
use App\Modules\Sales\Events\InvoiceIssued;
use App\Modules\Sales\Events\PaymentDeleted;
use App\Modules\Sales\Events\PaymentRecorded;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Product;
use Illuminate\Validation\ValidationException;

/**
 * Points et ventes :
 * - facture émise contenant un pack de points : le client est crédité (note de crédit : débité) ;
 * - paiement « points » : débit du client, limité aux articles payables en points ;
 * - paiement « points » supprimé : les points sont rendus.
 */
class SyncPoints
{
    public function __construct(private readonly PointsService $points) {}

    public function handleInvoiceIssued(InvoiceIssued $event): void
    {
        $invoice = $event->invoice;
        if ($invoice->is_deposit || ! $invoice->customer_id) {
            return;
        }
        $invoice->loadMissing(['lines', 'customer']);
        $products = Product::withTrashed()->whereIn('id', $invoice->lines->pluck('product_id')->filter())->whereNotNull('points_credit')->get()->keyBy('id');
        $total = 0.0;
        foreach ($invoice->lines as $line) {
            if ($p = $products->get($line->product_id)) {
                $total += (float) $line->quantity * (float) $p->points_credit;
            }
        }
        if (abs($total) < 0.005) {
            return;
        }
        $credit = $invoice->isCreditNote() ? -abs($total) : $total;
        $this->points->record($invoice->customer, $credit > 0 ? 'purchase' : 'cancel', $credit, [
            'reason' => $invoice->label(), 'source' => $invoice, 'store_id' => $invoice->store_id,
        ]);
    }

    public function handlePaymentRecorded(PaymentRecorded $event): void
    {
        $payment = $event->payment;
        if ($payment->method !== 'points') {
            return;
        }
        $invoice = $event->invoice;
        if (! $invoice->customer_id) {
            throw ValidationException::withMessages(['method' => 'Un paiement en points nécessite un client.']);
        }
        $invoice->loadMissing('customer');

        if ($invoice->isCreditNote()) { // remboursement en points
            $this->points->record($invoice->customer, 'refund', PointsService::pointsFor($payment->amount), ['reason' => $invoice->label(), 'source' => $payment, 'store_id' => $invoice->store_id]);

            return;
        }

        $eligible = self::eligibleAmount($invoice) - (float) $invoice->payments()->where('method', 'points')->whereKeyNot($payment->id)->sum('amount');
        if ((float) $payment->amount > $eligible + 0.005) {
            throw ValidationException::withMessages(['amount' => $eligible > 0
                ? 'Payable en points au maximum : '.number_format($eligible, 2, ',', ' ').' € (articles payables en points).'
                : 'Aucun article de cette facture n\'est payable en points.']);
        }
        $this->points->record($invoice->customer, 'use', '-'.PointsService::pointsFor($payment->amount), [
            'reason' => $invoice->label(), 'source' => $payment, 'store_id' => $invoice->store_id,
        ]);
    }

    public function handlePaymentDeleted(PaymentDeleted $event): void
    {
        $payment = $event->payment;
        if ($payment->method !== 'points' || ! $event->invoice->customer_id) {
            return;
        }
        $used = PointTransaction::where('source_type', $payment->getMorphClass())->where('source_id', $payment->id)->sum('points');
        if (abs((float) $used) > 0.004) {
            $this->points->record($event->invoice->customer, 'refund', -(float) $used, [
                'reason' => 'Paiement supprimé — '.$event->invoice->label(), 'source' => $payment, 'store_id' => $event->invoice->store_id, 'allow_negative' => true,
            ]);
        }
    }

    /**
     * Ticket de caisse : packs vendus (crédit), paiement en points (débit, limité aux articles payables
     * en points) ; remboursement : opérations inverses.
     */
    public function handlePosSale(PosSaleCompleted $event): void
    {
        $sale = $event->sale;
        $usesPoints = collect($sale->payments)->contains(fn ($p) => $p['method'] === 'points');
        if (! $sale->customer_id) {
            if ($usesPoints) {
                throw ValidationException::withMessages(['payments' => 'Un paiement en points nécessite un client.']);
            }

            return;
        }
        $sale->loadMissing(['lines', 'customer']);
        $products = Product::withTrashed()->whereIn('id', $sale->lines->pluck('product_id')->filter())->get()->keyBy('id');
        $options = ['reason' => $sale->label(), 'source' => $sale, 'store_id' => $sale->store_id, 'user' => $sale->user];

        $pack = 0.0;
        $eligible = 0.0;
        foreach ($sale->lines as $line) {
            $p = $products->get($line->product_id);
            if ($p?->points_credit) {
                $pack += (float) $line->quantity * (float) $p->points_credit;
            }
            if ($p?->payable_with_points) {
                $eligible += (float) $line->total;
            }
        }
        $paid = collect($sale->payments)->where('method', 'points')->sum(fn ($p) => (float) $p['amount']);

        if ($sale->isRefund()) {
            if (abs($paid) > 0.004) { // remboursement en points
                $this->points->record($sale->customer, 'refund', PointsService::pointsFor(abs($paid)), $options);
            }
            if (abs($pack) > 0.004) {
                $this->points->record($sale->customer, 'cancel', -abs($pack), $options + ['allow_negative' => true]);
            }

            return;
        }
        if ($paid > 0.004) {
            if ($paid > $eligible + 0.005) {
                throw ValidationException::withMessages(['payments' => $eligible > 0
                    ? 'Payable en points au maximum : '.number_format($eligible, 2, ',', ' ').' € (articles payables en points).'
                    : 'Aucun article du panier n\'est payable en points.']);
            }
            $this->points->record($sale->customer, 'use', '-'.PointsService::pointsFor($paid), $options);
        }
        if ($pack > 0.004) {
            $this->points->record($sale->customer, 'purchase', $pack, $options);
        }
    }

    /** Montant TVAC des lignes réglables en points. */
    public static function eligibleAmount(Invoice $invoice): float
    {
        $invoice->loadMissing('lines');
        $ids = Product::withTrashed()->whereIn('id', $invoice->lines->pluck('product_id')->filter())->where('payable_with_points', true)->pluck('id')->all();

        return round($invoice->lines->whereIn('product_id', $ids)->sum(fn ($l) => (float) $l->net_amount + (float) $l->vat_amount), 2);
    }

    public function subscribe(): array
    {
        return [
            InvoiceIssued::class => 'handleInvoiceIssued',
            PaymentRecorded::class => 'handlePaymentRecorded',
            PaymentDeleted::class => 'handlePaymentDeleted',
            PosSaleCompleted::class => 'handlePosSale',
        ];
    }
}
