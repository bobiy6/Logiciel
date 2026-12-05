<?php

namespace App\Modules\Loyalty\Support;

use App\Modules\Core\Services\FeatureManager;
use App\Modules\Loyalty\Listeners\SyncPoints;
use App\Modules\Sales\Models\Invoice;

/** Aide au paiement en points sur la fiche facture. */
class InvoicePoints
{
    public static function for(Invoice $invoice): ?array
    {
        if (! app(FeatureManager::class)->enabled('points') || ! $invoice->customer_id || $invoice->isCreditNote()) {
            return null;
        }
        $eligible = SyncPoints::eligibleAmount($invoice) - (float) $invoice->payments()->where('method', 'points')->sum('amount');

        return [
            'balance' => (float) $invoice->customer?->points_balance,
            'value' => PointsSettings::value(),
            'eligible' => max(0, round($eligible, 2)),
        ];
    }
}
