<?php

namespace App\Modules\Sales\Events;

use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

/** Paiement enregistré sur une facture (déclenché dans la transaction : un écouteur peut refuser en levant une exception). */
class PaymentRecorded
{
    use Dispatchable;

    public function __construct(public readonly Payment $payment, public readonly Invoice $invoice) {}
}
