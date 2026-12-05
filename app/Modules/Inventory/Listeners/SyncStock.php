<?php

namespace App\Modules\Inventory\Listeners;

use App\Modules\Core\Services\FeatureManager;
use App\Modules\Inventory\Models\Buyback;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Pos\Events\PosSaleCompleted;
use App\Modules\Sales\Events\InvoiceIssued;
use App\Modules\Sales\Models\Product;
use App\Modules\Workshop\Events\TicketClosed;

/**
 * Met le stock à jour à partir des ventes et des réparations :
 * - facture émise : sortie des articles (en priorité les pièces réservées pour le ticket) ;
 * - note de crédit émise : retour en stock ;
 * - ticket restitué : les pièces réservées non facturées sont sorties (« utilisé en réparation ») ;
 * - ticket abandonné / non réparable : les pièces prévues sont libérées.
 */
class SyncStock
{
    public function __construct(private readonly StockService $stock, private readonly FeatureManager $features) {}

    public function handleInvoiceIssued(InvoiceIssued $event): void
    {
        $invoice = $event->invoice;
        if (! $this->features->enabled('stock') || $invoice->is_deposit) {
            return;
        }
        $invoice->loadMissing(['lines', 'store']);
        $products = Product::withTrashed()->whereIn('id', $invoice->lines->pluck('product_id')->filter())->get()->keyBy('id');
        $options = ['source' => $invoice, 'reference' => $invoice->label(), 'invoice_id' => $invoice->id];

        foreach ($invoice->lines as $line) {
            $product = $products->get($line->product_id);
            if (! $product || ! $product->track_stock) {
                continue;
            }
            $qty = (float) $line->quantity;

            if ($invoice->isCreditNote()) {
                $this->stock->move($product, $invoice->store, 'return', $qty, $options);
                Buyback::where('product_id', $product->id)->where('sold_invoice_id', $invoice->credited_invoice_id)
                    ->get()->each(fn (Buyback $b) => $b->forceFill(['status' => 'in_stock', 'sold_invoice_id' => null, 'sold_at' => null])->save());

                continue;
            }
            if ($qty < 0) { // ligne de reprise / déduction
                $this->stock->move($product, $invoice->store, 'return', abs($qty), $options);

                continue;
            }

            if ($invoice->ticket_id) {
                $qty = $this->settleTicketParts($invoice->ticket_id, $product, $qty, $options);
            }
            if ($qty > 0) {
                $this->stock->move($product, $invoice->store, 'sale', -$qty, $options);
            }

            Buyback::where('product_id', $product->id)->where('status', 'in_stock')->get()
                ->each(fn (Buyback $b) => $b->forceFill(['status' => 'sold', 'sold_invoice_id' => $invoice->id, 'sold_at' => now()])->save());
        }
    }

    /** Rattache la vente aux pièces prévues pour le ticket ; renvoie la quantité restant à sortir du stock. */
    private function settleTicketParts(int $ticketId, Product $product, float $qty, array $options): float
    {
        $parts = TicketPart::where('ticket_id', $ticketId)->where('product_id', $product->id)->whereNull('invoice_id')
            ->whereIn('status', ['consumed', 'reserved'])->orderByRaw("status = 'consumed' desc")->orderBy('id')->get();

        foreach ($parts as $part) {
            if ($qty <= 0) {
                break;
            }
            if ($part->status === 'consumed') {
                // Déjà sortie du stock lors de la restitution : on la rattache simplement à la facture.
                $part->forceFill(['invoice_id' => $options['invoice_id']])->save();
            } else {
                $this->stock->consumePart($part, 'sale', $options);
            }
            $qty -= (float) $part->quantity;
        }

        return max(0, $qty);
    }

    /** Ticket de caisse : sortie immédiate du stock (remboursement : retour en stock). */
    public function handlePosSale(PosSaleCompleted $event): void
    {
        $sale = $event->sale;
        if (! $this->features->enabled('stock')) {
            return;
        }
        $sale->loadMissing(['lines', 'store']);
        $products = Product::withTrashed()->whereIn('id', $sale->lines->pluck('product_id')->filter())->get()->keyBy('id');
        $options = ['source' => $sale, 'reference' => $sale->label(), 'user' => $sale->user];
        foreach ($sale->lines as $line) {
            $product = $products->get($line->product_id);
            if (! $product || ! $product->track_stock) {
                continue;
            }
            $qty = (float) $line->quantity;
            $this->stock->move($product, $sale->store, $qty < 0 ? 'return' : 'sale', -$qty, $options);
            if ($qty > 0) {
                Buyback::where('product_id', $product->id)->where('status', 'in_stock')->get()
                    ->each(fn (Buyback $b) => $b->forceFill(['status' => 'sold', 'sold_pos_sale_id' => $sale->id, 'sold_at' => now()])->save());
            } else {
                Buyback::where('product_id', $product->id)->where('status', 'sold')->where('sold_pos_sale_id', $sale->refunded_sale_id)->get()
                    ->each(fn (Buyback $b) => $b->forceFill(['status' => 'in_stock', 'sold_pos_sale_id' => null, 'sold_at' => null])->save());
            }
        }
    }

    public function handleTicketClosed(TicketClosed $event): void
    {
        if (! $this->features->enabled('stock')) {
            return;
        }
        foreach (TicketPart::where('ticket_id', $event->ticket->id)->whereIn('status', TicketPart::OPEN)->get() as $part) {
            if ($event->pickedUp && $part->status === 'reserved') {
                $this->stock->consumePart($part, 'ticket_use');
            } elseif (! $event->pickedUp) {
                $this->stock->releasePart($part);
            }
        }
    }

    public function subscribe(): array
    {
        return [
            InvoiceIssued::class => 'handleInvoiceIssued',
            TicketClosed::class => 'handleTicketClosed',
            PosSaleCompleted::class => 'handlePosSale',
        ];
    }
}
