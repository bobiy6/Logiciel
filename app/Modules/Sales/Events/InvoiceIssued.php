<?php

namespace App\Modules\Sales\Events;

use App\Modules\Sales\Models\Invoice;
use Illuminate\Foundation\Events\Dispatchable;

/** Facture ou note de crédit émise (déclenché dans la transaction d'émission). */
class InvoiceIssued
{
    use Dispatchable;

    public function __construct(public readonly Invoice $invoice) {}
}
