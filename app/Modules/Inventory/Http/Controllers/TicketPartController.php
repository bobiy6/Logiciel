<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Inventory\Services\PurchaseService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Product;
use App\Modules\Workshop\Http\Controllers\TicketController;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Pièces prévues pour une réparation : réservation, annulation, commande au fournisseur. */
class TicketPartController extends Controller
{
    public function store(Request $request, Ticket $ticket, StockService $stock): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        abort_if($ticket->closed_at, 422, 'Ce ticket est clôturé.');
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:9999'],
        ]);
        $product = Product::where('is_active', true)->findOrFail($data['product_id']);
        $part = $stock->addPart($ticket, $product, $data['quantity'], $request->user());

        return back()->with('success', $part->status === 'reserved'
            ? "« {$product->name} » réservé pour ce ticket."
            : "« {$product->name} » n'est pas disponible en stock : pièce à commander.");
    }

    public function destroy(Request $request, TicketPart $part, StockService $stock): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $part->ticket);
        $stock->releasePart($part);

        return back()->with('success', 'Pièce retirée du ticket.');
    }

    /** Ajoute les pièces « à commander » du ticket aux commandes brouillon de leurs fournisseurs. */
    public function order(Request $request, Ticket $ticket, PurchaseService $purchases): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $parts = TicketPart::where('ticket_id', $ticket->id)->where('status', 'awaiting')->get();
        abort_if($parts->isEmpty(), 422, 'Aucune pièce à commander.');
        $orders = $purchases->orderParts($parts, $ticket->store, $request->user());

        return back()->with('success', 'Pièce(s) ajoutée(s) à la commande '.$orders->pluck('number')->join(', ').' (brouillon, à envoyer au fournisseur).');
    }
}
