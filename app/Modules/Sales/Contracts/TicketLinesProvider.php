<?php

namespace App\Modules\Sales\Contracts;

use App\Modules\Workshop\Models\Ticket;

/**
 * Lignes supplémentaires à facturer pour un ticket (ex. pièces prévues, module Stock).
 * Implémentations taguées « sales.ticket_lines » dans le conteneur.
 */
interface TicketLinesProvider
{
    /**
     * @return list<array{product_id?: int|null, product_type: string, description: string, quantity: mixed, unit_price_gross: string, vat_code: string}>
     */
    public function linesFor(Ticket $ticket): array;
}
