<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Sales\Models\Product;
use App\Modules\Workshop\Models\Ticket;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Seul point d'écriture du stock : chaque variation crée un mouvement (journal en ajout seul)
 * et met à jour, sous verrou, le niveau de stock du magasin.
 */
class StockService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Niveau de stock d'un article dans un magasin, créé au besoin et verrouillé. */
    public function level(Product $product, Store $store, bool $lock = true): StockLevel
    {
        StockLevel::query()->insertOrIgnore([
            'organization_id' => $store->organization_id, 'store_id' => $store->id, 'product_id' => $product->id,
            'quantity' => 0, 'reserved' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $query = StockLevel::query()->where('store_id', $store->id)->where('product_id', $product->id);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    /**
     * Mouvement de stock (quantité signée). Ne fait rien pour un article non suivi en stock.
     */
    public function move(Product $product, Store $store, string $type, float|string $quantity, array $options = []): ?StockMovement
    {
        if (! $product->track_stock || ! isset(StockMovement::TYPES[$type])) {
            return null;
        }
        $qty = BigDecimal::of((string) $quantity)->toScale(3, RoundingMode::HalfUp);
        if ($qty->isZero()) {
            return null;
        }

        return DB::transaction(function () use ($product, $store, $type, $qty, $options) {
            $level = $this->level($product, $store);
            $before = BigDecimal::of((string) $level->quantity);

            // Coût moyen pondéré, recalculé à chaque entrée valorisée.
            $unitCost = $options['unit_cost'] ?? null;
            if ($unitCost !== null && $qty->isPositive() && in_array($type, ['receipt', 'initial', 'buyback'], true)) {
                $this->updateAverageCost($product, $qty, (string) $unitCost);
            }

            $level->forceFill(['quantity' => (string) $before->plus($qty)])->save();

            /** @var Model|null $source */
            $source = $options['source'] ?? null;

            return StockMovement::create([
                'store_id' => $store->id,
                'product_id' => $product->id,
                'type' => $type,
                'quantity' => (string) $qty,
                'balance_after' => (string) $level->quantity,
                'unit_cost' => $unitCost ?? $product->getRawOriginal('cost_price'),
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'reference' => $options['reference'] ?? null,
                'notes' => $options['notes'] ?? null,
                'user_id' => $options['user']?->id ?? auth()->id(),
            ]);
        });
    }

    private function updateAverageCost(Product $product, BigDecimal $qty, string $unitCost): void
    {
        $product = Product::withTrashed()->lockForUpdate()->find($product->id);
        $onHand = BigDecimal::of((string) StockLevel::where('product_id', $product->id)->where('quantity', '>', 0)->sum('quantity'));
        $current = $product->getRawOriginal('cost_price');
        $newCost = $current === null || $onHand->isZero()
            ? BigDecimal::of($unitCost)
            : $onHand->multipliedBy($current)->plus($qty->multipliedBy($unitCost))->dividedBy($onHand->plus($qty), 4, RoundingMode::HalfUp);
        $product->forceFill(['cost_price' => (string) $newCost->toScale(4, RoundingMode::HalfUp)])->saveQuietly();
    }

    /** Variation de la quantité réservée (pièces mises de côté pour des tickets). */
    public function reserve(Product $product, Store $store, float|string $delta): void
    {
        if (! $product->track_stock) {
            return;
        }
        DB::transaction(function () use ($product, $store, $delta) {
            $level = $this->level($product, $store);
            $reserved = BigDecimal::of((string) $level->reserved)->plus((string) $delta);
            $level->forceFill(['reserved' => (string) ($reserved->isNegative() ? BigDecimal::zero() : $reserved)])->save();
        });
    }

    /** Correction d'inventaire : la quantité comptée devient le stock. */
    public function adjust(Product $product, Store $store, float|string $counted, ?string $reason, User $user): ?StockMovement
    {
        return DB::transaction(function () use ($product, $store, $counted, $reason, $user) {
            $level = $this->level($product, $store);
            $delta = BigDecimal::of((string) $counted)->minus((string) $level->quantity);
            $movement = $this->move($product, $store, 'adjustment', (string) $delta, ['notes' => $reason, 'user' => $user]);
            $this->audit->log('stock.adjusted', $product, ['quantity' => (string) $level->quantity], ['quantity' => (string) $counted, 'store' => $store->code, 'reason' => $reason]);

            return $movement;
        });
    }

    public function transfer(Product $product, Store $from, Store $to, float|string $quantity, User $user, ?string $notes = null): void
    {
        if ($from->id === $to->id || (float) $quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Transfert invalide.']);
        }
        DB::transaction(function () use ($product, $from, $to, $quantity, $user, $notes) {
            $this->move($product, $from, 'transfer_out', -1 * (float) $quantity, ['reference' => "Vers {$to->name}", 'notes' => $notes, 'user' => $user]);
            $this->move($product, $to, 'transfer_in', $quantity, ['reference' => "Depuis {$from->name}", 'notes' => $notes, 'user' => $user]);
            $this->audit->log('stock.transferred', $product, null, ['from' => $from->code, 'to' => $to->code, 'quantity' => (string) $quantity]);
        });
    }

    // ---------------------------------------------------------------- Pièces des tickets

    /** Prévoit une pièce pour un ticket : réservée si disponible, sinon « à commander ». */
    public function addPart(Ticket $ticket, Product $product, float|string $quantity, User $user): TicketPart
    {
        if ((float) $quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Quantité invalide.']);
        }

        return DB::transaction(function () use ($ticket, $product, $quantity, $user) {
            $ticket->loadMissing('store');
            $status = 'reserved';
            if ($product->track_stock) {
                $level = $this->level($product, $ticket->store);
                if ($level->available() < (float) $quantity) {
                    $status = 'awaiting';
                }
            }
            $part = TicketPart::create([
                'store_id' => $ticket->store_id, 'ticket_id' => $ticket->id, 'product_id' => $product->id,
                'quantity' => $quantity, 'unit_price' => $product->price, 'status' => $status, 'created_by' => $user->id,
            ]);
            if ($status === 'reserved') {
                $this->reserve($product, $ticket->store, $quantity);
            }

            return $part;
        });
    }

    /** Annule une pièce prévue (libère la réservation). */
    public function releasePart(TicketPart $part): void
    {
        if (! in_array($part->status, TicketPart::OPEN, true)) {
            throw ValidationException::withMessages(['part' => 'Cette pièce a déjà été utilisée.']);
        }
        DB::transaction(function () use ($part) {
            $part->loadMissing(['product', 'store']);
            if ($part->status === 'reserved') {
                $this->reserve($part->product, $part->store, -1 * (float) $part->quantity);
            }
            $part->update(['status' => 'released']);
        });
    }

    /**
     * Sortie de stock d'une pièce (réparation terminée ou facturée).
     *
     * @param  string  $type  ticket_use | sale
     */
    public function consumePart(TicketPart $part, string $type = 'ticket_use', array $options = []): void
    {
        if ($part->status === 'consumed' || $part->status === 'released') {
            return;
        }
        DB::transaction(function () use ($part, $type, $options) {
            $part->loadMissing(['product', 'store', 'ticket']);
            if ($part->status === 'reserved') {
                $this->reserve($part->product, $part->store, -1 * (float) $part->quantity);
            }
            $this->move($part->product, $part->store, $type, -1 * (float) $part->quantity, $options + [
                'source' => $part->ticket, 'reference' => 'Ticket '.$part->ticket?->number,
            ]);
            $part->forceFill(['status' => 'consumed', 'consumed_at' => now(), 'invoice_id' => $options['invoice_id'] ?? $part->invoice_id])->save();
        });
    }

    /** Une pièce commandée vient d'arriver : réservée pour son ticket, note sur le ticket. */
    public function partArrived(TicketPart $part, ?User $user = null): void
    {
        DB::transaction(function () use ($part) {
            $part->loadMissing(['product', 'store', 'ticket']);
            $this->reserve($part->product, $part->store, $part->quantity);
            $part->update(['status' => 'reserved']);
            $part->ticket?->notes()->create([
                'type' => 'system', 'author_name' => 'Système',
                'body' => "Pièce reçue et réservée : {$part->product->name} (× ".rtrim(rtrim((string) $part->quantity, '0'), '.').').',
            ]);
        });
    }
}
