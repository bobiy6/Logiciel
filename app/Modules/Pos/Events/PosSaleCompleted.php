<?php

namespace App\Modules\Pos\Events;

use App\Modules\Pos\Models\PosSale;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Ticket de caisse enregistré (vente ou remboursement), émis dans la transaction :
 * le stock et les points s'y abonnent ; un abonné peut annuler la vente en levant une exception.
 */
class PosSaleCompleted
{
    use Dispatchable;

    public function __construct(public readonly PosSale $sale) {}
}
