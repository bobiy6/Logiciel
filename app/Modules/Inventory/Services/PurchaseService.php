<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Sequences\SequenceGenerator;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\PurchaseOrderLine;
use App\Modules\Inventory\Models\PurchaseReceipt;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Inventory\Support\InventorySettings;
use App\Modules\Sales\Models\Product;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Services\TicketService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Commandes fournisseurs : brouillon → commandée → reçue (en partie ou totalement).
 * Une réception met à jour le stock, le coût moyen et réserve les pièces attendues par les tickets.
 */
class PurchaseService
{
    public const PATTERN = '{store}-CF{year}-{n:5}';

    public function __construct(
        private readonly SequenceGenerator $sequences,
        private readonly StockService $stock,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  list<array{product_id: int, quantity: mixed, unit_cost?: mixed, description?: string|null, supplier_sku?: string|null}>  $lines
     */
    public function create(array $data, array $lines, Store $store, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $lines, $store, $user) {
            $supplier = Supplier::findOrFail($data['supplier_id']);
            $seq = $this->sequences->next('purchase_order', $store, null, self::PATTERN);
            $order = new PurchaseOrder([
                'supplier_id' => $supplier->id,
                'expected_at' => $data['expected_at'] ?? null,
                'supplier_reference' => $data['supplier_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $order->forceFill([
                'store_id' => $store->id, 'number' => $seq['formatted'], 'year' => $seq['year'], 'sequence' => $seq['number'],
                'created_by' => $user->id,
            ])->save();
            $this->syncLines($order, $lines);

            return $order->refresh();
        });
    }

    public function update(PurchaseOrder $order, array $data, array $lines): PurchaseOrder
    {
        $this->ensureDraft($order);

        return DB::transaction(function () use ($order, $data, $lines) {
            $order->update(array_intersect_key($data, array_flip(['supplier_id', 'expected_at', 'supplier_reference', 'notes'])));
            $this->syncLines($order, $lines);

            return $order->refresh();
        });
    }

    private function syncLines(PurchaseOrder $order, array $lines): void
    {
        $products = Product::withTrashed()->whereIn('id', collect($lines)->pluck('product_id'))->get()->keyBy('id');
        $keep = [];
        foreach (array_values($lines) as $i => $line) {
            $product = $products->get($line['product_id']) ?? throw ValidationException::withMessages(["lines.$i.product_id" => 'Article introuvable.']);
            if ((float) $line['quantity'] <= 0) {
                throw ValidationException::withMessages(["lines.$i.quantity" => 'Quantité invalide.']);
            }
            $attributes = [
                'position' => $i,
                'product_id' => $product->id,
                'description' => trim($line['description'] ?? '') ?: $product->name,
                'supplier_sku' => $line['supplier_sku'] ?? $product->supplier_sku,
                'quantity' => $line['quantity'],
                'unit_cost' => $line['unit_cost'] ?? $product->getRawOriginal('cost_price') ?? 0,
            ];
            $existing = ! empty($line['id']) ? $order->lines()->whereKey($line['id'])->first() : null;
            $keep[] = $existing ? tap($existing)->update($attributes)->id : $order->lines()->create($attributes)->id;
        }
        // Lignes retirées : les pièces de tickets qui y étaient liées redeviennent « à commander ».
        $removed = $order->lines()->whereNotIn('id', $keep)->pluck('id');
        TicketPart::whereIn('purchase_order_line_id', $removed)->where('status', 'ordered')->update(['status' => 'awaiting', 'purchase_order_line_id' => null]);
        $order->lines()->whereIn('id', $removed)->delete();
        $this->refreshTotal($order);
    }

    private function refreshTotal(PurchaseOrder $order): void
    {
        $total = $order->lines()->get()->reduce(
            fn (BigDecimal $c, PurchaseOrderLine $l) => $c->plus(BigDecimal::of((string) $l->quantity)->multipliedBy((string) $l->unit_cost)),
            BigDecimal::zero()
        );
        $order->forceFill(['total_net' => (string) $total->toScale(2, RoundingMode::HalfUp)])->save();
    }

    public function markOrdered(PurchaseOrder $order, User $user): PurchaseOrder
    {
        $this->ensureDraft($order);
        if ($order->lines()->count() === 0) {
            throw ValidationException::withMessages(['order' => 'Ajoutez au moins une ligne avant de passer la commande.']);
        }
        $order->loadMissing('supplier');
        $order->forceFill([
            'status' => 'ordered',
            'ordered_at' => now(),
            'expected_at' => $order->expected_at ?? ($order->supplier->lead_time_days ? now()->addDays($order->supplier->lead_time_days)->toDateString() : null),
        ])->save();
        $this->audit->log('purchases.ordered', $order, null, ['number' => $order->number, 'total_net' => (string) $order->total_net]);

        return $order;
    }

    public function cancel(PurchaseOrder $order, User $user): PurchaseOrder
    {
        if (! in_array($order->status, ['draft', 'ordered'], true) || $order->lines()->where('quantity_received', '>', 0)->exists()) {
            throw ValidationException::withMessages(['order' => 'Une commande déjà reçue (même en partie) ne peut plus être annulée.']);
        }
        DB::transaction(function () use ($order) {
            TicketPart::whereIn('purchase_order_line_id', $order->lines()->pluck('id'))->where('status', 'ordered')
                ->update(['status' => 'awaiting', 'purchase_order_line_id' => null]);
            $order->forceFill(['status' => 'cancelled'])->save();
        });
        $this->audit->log('purchases.cancelled', $order, null, ['number' => $order->number]);

        return $order;
    }

    /**
     * Réception (partielle ou totale).
     *
     * @param  array<int, mixed>  $quantities  [line_id => quantité reçue]
     */
    public function receive(PurchaseOrder $order, array $quantities, ?string $deliveryNote, User $user): PurchaseReceipt
    {
        if (! $order->isOpen()) {
            throw ValidationException::withMessages(['order' => 'Seule une commande passée peut être réceptionnée.']);
        }

        return DB::transaction(function () use ($order, $quantities, $deliveryNote, $user) {
            $order = PurchaseOrder::with(['lines.product', 'store'])->lockForUpdate()->findOrFail($order->id);
            $received = [];
            $tickets = [];

            foreach ($order->lines as $line) {
                $qty = round((float) ($quantities[$line->id] ?? 0), 3);
                if ($qty <= 0) {
                    continue;
                }
                if ($qty > $line->remaining() + 0.0005) {
                    throw ValidationException::withMessages(["quantities.{$line->id}" => "Quantité supérieure au reste à recevoir pour « {$line->description} »."]);
                }
                $line->quantity_received = (string) BigDecimal::of((string) $line->quantity_received)->plus((string) $qty);
                $line->save();

                $this->stock->move($line->product, $order->store, 'receipt', $qty, [
                    'unit_cost' => (string) $line->unit_cost, 'source' => $order, 'reference' => 'Commande '.$order->number, 'user' => $user,
                ]);
                $received[] = ['line_id' => $line->id, 'product_id' => $line->product_id, 'description' => $line->description, 'quantity' => $qty, 'unit_cost' => (string) $line->unit_cost];

                // Pièces attendues par des tickets : réservées dans l'ordre d'arrivée des demandes.
                $available = $qty;
                foreach ($line->ticketParts()->where('status', 'ordered')->orderBy('id')->get() as $part) {
                    if ((float) $part->quantity > $available + 0.0005) {
                        break;
                    }
                    $this->stock->partArrived($part, $user);
                    $available -= (float) $part->quantity;
                    $tickets[$part->ticket_id] = true;
                }
            }

            if ($received === []) {
                throw ValidationException::withMessages(['quantities' => 'Indiquez au moins une quantité reçue.']);
            }

            $complete = $order->lines->every(fn (PurchaseOrderLine $l) => $l->remaining() <= 0);
            $order->forceFill(['status' => $complete ? 'received' : 'partial', 'received_at' => $complete ? now() : null])->save();

            $receipt = PurchaseReceipt::create([
                'store_id' => $order->store_id, 'purchase_order_id' => $order->id, 'delivery_note' => $deliveryNote,
                'lines' => $received, 'user_id' => $user->id,
            ]);
            $this->audit->log('purchases.received', $order, null, ['number' => $order->number, 'lines' => count($received), 'complete' => $complete]);

            $this->advanceTickets(array_keys($tickets), $user);

            return $receipt;
        });
    }

    /** Toutes les pièces d'un ticket sont là : passage au statut choisi dans les réglages (ex. « En réparation »). */
    private function advanceTickets(array $ticketIds, User $user): void
    {
        $statusId = InventorySettings::get('parts_received_status_id');
        $status = $statusId ? TicketStatus::find($statusId) : null;
        if (! $status) {
            return;
        }
        foreach (Ticket::whereIn('id', $ticketIds)->whereNull('closed_at')->get() as $ticket) {
            $waiting = TicketPart::where('ticket_id', $ticket->id)->whereIn('status', ['awaiting', 'ordered'])->exists();
            if (! $waiting) {
                app(TicketService::class)->changeStatus($ticket, $status, $user);
            }
        }
    }

    /**
     * Place des pièces « à commander » dans les commandes brouillon de leurs fournisseurs (créées au besoin).
     *
     * @param  Collection<int, TicketPart>  $parts
     * @return Collection<int, PurchaseOrder>
     */
    public function orderParts(Collection $parts, Store $store, User $user): Collection
    {
        $parts->loadMissing('product');
        $missing = $parts->filter(fn (TicketPart $p) => ! $p->product->supplier_id)->map(fn ($p) => $p->product->name)->unique();
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['parts' => 'Aucun fournisseur défini pour : '.$missing->join(', ').'. Indiquez-le dans le catalogue.']);
        }

        return DB::transaction(function () use ($parts, $store, $user) {
            $orders = collect();
            foreach ($parts->where('status', 'awaiting')->groupBy(fn ($p) => $p->product->supplier_id) as $supplierId => $group) {
                $order = $this->draftFor((int) $supplierId, $store, $user);
                foreach ($group as $part) {
                    $line = $this->addToOrder($order, $part->product, (float) $part->quantity);
                    $part->update(['status' => 'ordered', 'purchase_order_line_id' => $line->id]);
                }
                $this->refreshTotal($order);
                $orders->push($order);
            }

            return $orders;
        });
    }

    /**
     * Articles sous le seuil d'alerte ou attendus par des tickets, avec la quantité conseillée.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function suggestions(Store $store): Collection
    {
        $onOrder = PurchaseOrderLine::query()
            ->whereHas('order', fn ($q) => $q->where('store_id', $store->id)->whereIn('status', ['draft', 'ordered', 'partial']))
            ->selectRaw('product_id, sum(quantity - quantity_received) as qty')->groupBy('product_id')->pluck('qty', 'product_id');
        $awaiting = TicketPart::where('store_id', $store->id)->where('status', 'awaiting')
            ->selectRaw('product_id, sum(quantity) as qty')->groupBy('product_id')->pluck('qty', 'product_id');

        $levels = StockLevel::with('product.supplier')->where('store_id', $store->id)
            ->where(fn ($q) => $q->whereNotNull('min_quantity')->orWhereIn('product_id', $awaiting->keys()))->get()->keyBy('product_id');
        // Article attendu par un ticket mais jamais stocké dans ce magasin.
        foreach ($awaiting->keys()->diff($levels->keys()) as $productId) {
            $levels[$productId] = $this->stock->level(Product::with('supplier')->findOrFail($productId), $store, false)->load('product.supplier');
        }

        return $levels->map(function (StockLevel $level) use ($onOrder, $awaiting) {
            $product = $level->product;
            if (! $product || ! $product->track_stock || $product->trashed()) {
                return null;
            }
            $need = (float) ($level->min_quantity ?? 0) + (float) ($awaiting[$product->id] ?? 0) - $level->available() - (float) ($onOrder[$product->id] ?? 0);
            if ($need <= 0) {
                return null;
            }

            return [
                'product_id' => $product->id, 'name' => $product->name, 'sku' => $product->sku,
                'supplier_id' => $product->supplier_id, 'supplier' => $product->supplier?->name,
                'available' => round($level->available(), 3), 'min_quantity' => $level->min_quantity !== null ? (float) $level->min_quantity : null,
                'on_order' => (float) ($onOrder[$product->id] ?? 0), 'awaiting' => (float) ($awaiting[$product->id] ?? 0),
                'quantity' => max(ceil($need), (float) ($level->reorder_quantity ?? 0)),
            ];
        })->filter()->sortBy(['supplier', 'name'])->values();
    }

    /**
     * Crée les commandes brouillon (une par fournisseur) à partir des suggestions retenues.
     *
     * @param  list<array{product_id: int, quantity: mixed}>  $items
     * @return Collection<int, PurchaseOrder>
     */
    public function createFromSuggestions(array $items, Store $store, User $user): Collection
    {
        $products = Product::whereIn('id', collect($items)->pluck('product_id'))->get()->keyBy('id');
        $missing = $products->whereNull('supplier_id')->pluck('name');
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['items' => 'Aucun fournisseur défini pour : '.$missing->join(', ').'.']);
        }

        return DB::transaction(function () use ($items, $products, $store, $user) {
            $orders = collect();
            foreach (collect($items)->filter(fn ($i) => (float) $i['quantity'] > 0)->groupBy(fn ($i) => $products[$i['product_id']]->supplier_id) as $supplierId => $group) {
                $order = $this->draftFor((int) $supplierId, $store, $user);
                foreach ($group as $item) {
                    $product = $products[$item['product_id']];
                    $line = $this->addToOrder($order, $product, (float) $item['quantity']);
                    // Les pièces attendues par des tickets suivent la commande.
                    TicketPart::where('store_id', $store->id)->where('product_id', $product->id)->where('status', 'awaiting')
                        ->update(['status' => 'ordered', 'purchase_order_line_id' => $line->id]);
                }
                $this->refreshTotal($order);
                $orders->push($order);
            }

            return $orders;
        });
    }

    private function draftFor(int $supplierId, Store $store, User $user): PurchaseOrder
    {
        return PurchaseOrder::where('store_id', $store->id)->where('supplier_id', $supplierId)->where('status', 'draft')->latest('id')->first()
            ?? $this->create(['supplier_id' => $supplierId], [], $store, $user);
    }

    private function addToOrder(PurchaseOrder $order, Product $product, float $quantity): PurchaseOrderLine
    {
        $line = $order->lines()->where('product_id', $product->id)->first();
        if ($line) {
            $line->update(['quantity' => (string) BigDecimal::of((string) $line->quantity)->plus((string) $quantity)]);

            return $line;
        }

        return $order->lines()->create([
            'position' => (int) $order->lines()->max('position') + 1,
            'product_id' => $product->id, 'description' => $product->name, 'supplier_sku' => $product->supplier_sku,
            'quantity' => $quantity, 'unit_cost' => $product->getRawOriginal('cost_price') ?? 0,
        ]);
    }

    private function ensureDraft(PurchaseOrder $order): void
    {
        if (! $order->isDraft()) {
            throw ValidationException::withMessages(['order' => 'Seule une commande brouillon peut être modifiée.']);
        }
    }
}
