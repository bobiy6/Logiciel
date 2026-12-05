<?php

namespace App\Modules\Pos\Services;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Sequences\SequenceGenerator;
use App\Modules\Pos\Events\PosSaleCompleted;
use App\Modules\Pos\Models\CashMovement;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\PosSaleLine;
use App\Modules\Pos\Models\Register;
use App\Modules\Pos\Models\RegisterSession;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Services\DocumentPresenter;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Sales\Support\DocumentCalculator;
use App\Modules\Sales\Support\VatRates;
use App\Modules\Workshop\Models\Customer;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Caisse : ouverture avec fond de caisse, ventes au comptoir (ticket figé et chaîné, ou facture
 * au choix du client), remboursements, mouvements d'espèces, clôture avec rapport Z numéroté,
 * grand total perpétuel et chaînage par hash (inaltérabilité, sécurisation, conservation, archivage).
 */
class PosService
{
    public const SALE_PATTERN = '{store}-T{year}-{n:6}';

    public const Z_PATTERN = '{store}-Z{year}-{n:5}';

    public function __construct(
        private readonly SequenceGenerator $sequences,
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $audit,
    ) {}

    /** Moyens de paiement acceptés en caisse (pas de virement au comptoir). */
    public static function methods(Store $store, bool $withCustomer): array
    {
        return array_diff_key(InvoiceService::paymentMethods($store, $withCustomer), ['transfer' => true]);
    }

    public function open(Register $register, string|float $float, User $user): RegisterSession
    {
        abort_unless($register->is_active, 422, 'Cette caisse est désactivée.');

        return DB::transaction(function () use ($register, $float, $user) {
            Register::lockForUpdate()->findOrFail($register->id);
            if (RegisterSession::where('register_id', $register->id)->where('status', 'open')->exists()) {
                throw ValidationException::withMessages(['register' => 'Cette caisse est déjà ouverte.']);
            }
            $session = new RegisterSession;
            $session->forceFill([
                'store_id' => $register->store_id, 'register_id' => $register->id, 'status' => 'open',
                'opened_by' => $user->id, 'opened_at' => now(), 'opening_float' => self::money($float),
            ])->save();
            $this->audit->log('pos.opened', $session, null, ['register' => $register->name, 'opening_float' => self::money($float)]);

            return $session;
        });
    }

    public function cashMovement(RegisterSession $session, string $type, string|float $amount, string $reason, User $user): CashMovement
    {
        $this->assertOpen($session);
        if (! isset(CashMovement::TYPES[$type]) || (float) $amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Montant invalide.']);
        }
        $movement = CashMovement::create([
            'store_id' => $session->store_id, 'register_session_id' => $session->id, 'type' => $type,
            'amount' => self::money($amount), 'reason' => $reason, 'user_id' => $user->id,
        ]);
        $this->audit->log('pos.cash_movement', $session, null, ['type' => $type, 'amount' => self::money($amount), 'reason' => $reason]);

        return $movement;
    }

    /**
     * Encaissement.
     *
     * @param  list<array{product_id?: ?int, description?: string, quantity: mixed, unit_price?: mixed, discount_percent?: mixed, vat_code?: string}>  $lines
     * @param  list<array{method: string, amount: mixed}>  $payments
     * @param  array{cash_given?: mixed, document?: string}  $options  document : « receipt » (ticket) ou « invoice »
     */
    public function checkout(RegisterSession $session, array $lines, array $payments, ?Customer $customer, User $user, array $options = []): PosSale|Invoice
    {
        $this->assertOpen($session);
        $store = $session->store ?? Store::findOrFail($session->store_id);
        $prepared = $this->prepareLines($store, $lines);
        $computed = DocumentCalculator::compute($prepared, 'gross');
        $total = BigDecimal::of($computed['total_gross']);
        if ($total->isNegativeOrZero()) {
            throw ValidationException::withMessages(['lines' => 'Le total doit être positif (utilisez un remboursement pour rendre de l\'argent).']);
        }
        [$payments, $cashGiven, $change] = $this->preparePayments($store, $payments, $total, $customer, $options['cash_given'] ?? null);

        if (($options['document'] ?? 'receipt') === 'invoice') {
            if (! $customer) {
                throw ValidationException::withMessages(['customer_id' => 'Une facture nécessite un client.']);
            }

            return $this->checkoutInvoice($session, $store, $prepared, $payments, $customer, $user);
        }

        return DB::transaction(function () use ($session, $store, $prepared, $computed, $payments, $customer, $user, $cashGiven, $change) {
            $sale = $this->persist($session, $store, 'sale', $prepared, $computed, $payments, $customer, $user, null, $cashGiven, $change);
            PosSaleCompleted::dispatch($sale);

            return $sale;
        });
    }

    /**
     * Remboursement (total ou partiel) d'un ticket : nouveau ticket négatif, lié à l'original.
     *
     * @param  array<int, mixed>  $quantities  [line_id => quantité à rembourser]
     */
    public function refund(PosSale $original, RegisterSession $session, array $quantities, string $method, User $user, string $reason): PosSale
    {
        $this->assertOpen($session);
        if ($original->isRefund()) {
            throw ValidationException::withMessages(['sale' => 'Un remboursement ne peut pas être remboursé.']);
        }
        $store = $session->store ?? Store::findOrFail($session->store_id);
        $methods = self::methods($store, (bool) $original->customer_id);
        if (! isset($methods[$method])) {
            throw ValidationException::withMessages(['method' => 'Moyen de remboursement non disponible.']);
        }

        return DB::transaction(function () use ($original, $session, $store, $quantities, $method, $methods, $user, $reason) {
            PosSale::lockForUpdate()->findOrFail($original->id);
            $already = PosSaleLine::whereIn('pos_sale_id', $original->refunds()->pluck('id'))->whereNotNull('refunded_line_id')
                ->selectRaw('refunded_line_id, sum(quantity) as qty')->groupBy('refunded_line_id')->pluck('qty', 'refunded_line_id');
            $prepared = [];
            foreach ($original->lines as $line) {
                $qty = (float) ($quantities[$line->id] ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                $left = (float) $line->quantity + (float) ($already[$line->id] ?? 0);
                if ($qty > $left + 0.0005) {
                    throw ValidationException::withMessages(['quantities' => "« {$line->description} » : au maximum ".rtrim(rtrim(number_format($left, 3, ',', ''), '0'), ',').' à rembourser.']);
                }
                $prepared[] = [
                    'position' => count($prepared), 'product_id' => $line->product_id, 'refunded_line_id' => $line->id, 'product_type' => $line->product_type,
                    'description' => $line->description, 'quantity' => (string) (-$qty), 'unit_price' => (string) $line->unit_price,
                    'discount_percent' => (string) $line->discount_percent, 'vat_code' => $line->vat_code, 'vat_rate' => (string) $line->vat_rate,
                    'vat_scheme' => $line->vat_scheme, 'unit_cost' => $line->getRawOriginal('unit_cost'),
                ];
            }
            if (! $prepared) {
                throw ValidationException::withMessages(['quantities' => 'Sélectionnez au moins un article à rembourser.']);
            }
            $computed = DocumentCalculator::compute($prepared, 'gross');
            $payments = [['method' => $method, 'label' => $methods[$method], 'amount' => $computed['total_gross']]];
            $refund = $this->persist($session, $store, 'refund', $prepared, $computed, $payments, $original->customer, $user, $original);
            $this->audit->log('pos.refunded', $refund, null, ['original' => $original->number, 'amount' => $computed['total_gross'], 'reason' => $reason]);
            PosSaleCompleted::dispatch($refund);

            return $refund;
        });
    }

    /** Réimpression : le compteur figure sur le ticket (« DUPLICATA »). */
    public function reprint(PosSale $sale): PosSale
    {
        $sale->forceFill(['print_count' => $sale->print_count + 1])->save();
        if ($sale->print_count > 1) {
            $this->audit->log('pos.reprinted', $sale, null, ['copy' => $sale->print_count]);
        }

        return $sale;
    }

    /** Rapport de la session (X en cours de journée, Z à la clôture). */
    public function report(RegisterSession $session): array
    {
        if (! $session->isOpen() && $session->report) {
            return $session->report;
        }
        $sales = PosSale::where('register_session_id', $session->id)->get();
        $methods = [];
        foreach ($sales as $sale) {
            foreach ($sale->payments as $p) {
                $methods[$p['method']] ??= ['label' => $p['label'], 'amount' => BigDecimal::zero(), 'count' => 0];
                $methods[$p['method']]['amount'] = $methods[$p['method']]['amount']->plus($p['amount']);
                $methods[$p['method']]['count']++;
            }
        }
        $invoicePayments = Payment::where('register_session_id', $session->id)->get();
        $labels = InvoiceService::paymentMethods($session->store ?? Store::findOrFail($session->store_id), true);
        foreach ($invoicePayments as $p) {
            $methods[$p->method] ??= ['label' => $labels[$p->method] ?? $p->method, 'amount' => BigDecimal::zero(), 'count' => 0];
            $methods[$p->method]['amount'] = $methods[$p->method]['amount']->plus((string) $p->amount);
            $methods[$p->method]['count']++;
        }

        $vat = [];
        foreach ($sales as $sale) {
            foreach ($sale->vat_breakdown as $row) {
                $key = ($row['margin'] ?? false ? 'm' : '').$row['rate'];
                $vat[$key] ??= ['rate' => $row['rate'], 'margin' => (bool) ($row['margin'] ?? false), 'base' => BigDecimal::zero(), 'vat' => BigDecimal::zero(), 'total' => BigDecimal::zero()];
                foreach (['base', 'vat', 'total'] as $f) {
                    $vat[$key][$f] = $vat[$key][$f]->plus((string) $row[$f]);
                }
            }
        }

        $movements = CashMovement::where('register_session_id', $session->id)->get();
        $in = BigDecimal::of((string) $movements->where('type', 'in')->sum('amount'));
        $out = BigDecimal::of((string) $movements->where('type', 'out')->sum('amount'));
        $cash = isset($methods['cash']) ? $methods['cash']['amount'] : BigDecimal::zero();
        $salesTotal = $sales->reduce(fn ($c, $s) => $c->plus((string) $s->total_gross), BigDecimal::zero());
        $invoiceTotal = $invoicePayments->reduce(fn ($c, $p) => $c->plus((string) $p->amount), BigDecimal::zero());

        $str = fn (BigDecimal $d) => (string) $d->toScale(2, RoundingMode::HalfUp);
        ksort($vat);

        return [
            'sales_count' => $sales->where('type', 'sale')->count(),
            'refunds_count' => $sales->where('type', 'refund')->count(),
            'sales_gross' => $str($sales->where('type', 'sale')->reduce(fn ($c, $s) => $c->plus((string) $s->total_gross), BigDecimal::zero())),
            'refunds_gross' => $str($sales->where('type', 'refund')->reduce(fn ($c, $s) => $c->plus((string) $s->total_gross), BigDecimal::zero())),
            'receipts_total' => $str($salesTotal),
            'invoice_payments_count' => $invoicePayments->count(),
            'invoice_payments_total' => $str($invoiceTotal),
            'total' => $str($salesTotal->plus($invoiceTotal)),
            'first_number' => $sales->sortBy('sequence')->first()?->number,
            'last_number' => $sales->sortBy('sequence')->last()?->number,
            'methods' => collect($methods)->map(fn ($m, $k) => ['method' => $k, 'label' => $m['label'], 'count' => $m['count'], 'amount' => $str($m['amount'])])->values()->all(),
            'vat' => collect($vat)->map(fn ($v) => ['rate' => $v['rate'], 'margin' => $v['margin'], 'base' => $str($v['base']), 'vat' => $str($v['vat']), 'total' => $str($v['total'])])->values()->all(),
            'opening_float' => (string) $session->opening_float,
            'cash_in' => $str($in),
            'cash_out' => $str($out),
            'cash_sales' => $str($cash),
            'expected_cash' => $str(BigDecimal::of((string) $session->opening_float)->plus($cash)->plus($in)->minus($out)),
        ];
    }

    /** Clôture : rapport Z numéroté sans trou, figé, grand total perpétuel, chaînage par hash. */
    public function close(RegisterSession $session, string|float $counted, ?string $notes, User $user): RegisterSession
    {
        return DB::transaction(function () use ($session, $counted, $notes, $user) {
            $session = RegisterSession::lockForUpdate()->findOrFail($session->id);
            $this->assertOpen($session);
            $store = Store::findOrFail($session->store_id);
            $report = $this->report($session);
            $seq = $this->sequences->next('pos_z', $store, null, self::Z_PATTERN);
            $previous = RegisterSession::where('store_id', $store->id)->where('status', 'closed')->orderByDesc('closed_at')->orderByDesc('id')->first();
            $grand = BigDecimal::of((string) ($previous?->grand_total ?? '0'))->plus($report['total']);
            $counted = self::money($counted);

            $session->forceFill([
                'status' => 'closed', 'number' => $seq['formatted'], 'year' => $seq['year'], 'sequence' => $seq['number'],
                'closed_by' => $user->id, 'closed_at' => now(), 'expected_cash' => $report['expected_cash'], 'counted_cash' => $counted,
                'cash_difference' => (string) BigDecimal::of($counted)->minus($report['expected_cash']), 'total_gross' => $report['total'],
                'grand_total' => (string) $grand->toScale(2), 'report' => $report, 'closing_notes' => $notes, 'previous_hash' => $previous?->hash,
            ]);
            $session->hash = self::zHash($session);
            $session->save();
            $this->audit->log('pos.closed', $session, null, ['number' => $session->number, 'total' => $report['total'], 'difference' => (string) $session->cash_difference, 'hash' => $session->hash]);

            return $session;
        });
    }

    public static function saleHash(PosSale $sale): string
    {
        return self::digest([
            'previous' => $sale->previous_hash, 'number' => $sale->number, 'type' => $sale->type,
            'issued_at' => $sale->issued_at->format('Y-m-d H:i:s'), 'customer_id' => $sale->customer_id,
            'total_net' => self::money($sale->total_net), 'total_vat' => self::money($sale->total_vat), 'total_gross' => self::money($sale->total_gross),
            'payments' => collect($sale->payments)->map(fn ($p) => [$p['method'], self::money($p['amount'])])->all(),
            'lines' => $sale->lines->map(fn ($l) => [$l->description, self::dec($l->quantity, 3), self::dec($l->unit_price, 4), self::dec($l->discount_percent, 2), self::dec($l->vat_rate, 2), self::dec($l->total, 2)])->all(),
        ]);
    }

    public static function zHash(RegisterSession $s): string
    {
        return self::digest([
            'previous' => $s->previous_hash, 'number' => $s->number, 'register_id' => $s->register_id,
            'opened_at' => $s->opened_at->format('Y-m-d H:i:s'), 'closed_at' => $s->closed_at->format('Y-m-d H:i:s'),
            'total' => self::money($s->total_gross), 'grand_total' => self::money($s->grand_total),
            'counted' => self::money($s->counted_cash), 'expected' => self::money($s->expected_cash),
            'first' => $s->report['first_number'] ?? null, 'last' => $s->report['last_number'] ?? null,
        ]);
    }

    private function persist(RegisterSession $session, Store $store, string $type, array $prepared, array $computed, array $payments, ?Customer $customer, User $user, ?PosSale $original, ?string $cashGiven = null, ?string $change = null): PosSale
    {
        $seq = $this->sequences->next('pos_sale', $store, null, self::SALE_PATTERN);
        $previous = PosSale::where('store_id', $store->id)->orderByDesc('id')->value('hash');

        $sale = new PosSale;
        $sale->forceFill([
            'store_id' => $store->id, 'register_id' => $session->register_id, 'register_session_id' => $session->id,
            'customer_id' => $customer?->id, 'type' => $type, 'refunded_sale_id' => $original?->id,
            'number' => $seq['formatted'], 'year' => $seq['year'], 'sequence' => $seq['number'], 'issued_at' => now()->startOfSecond(),
            'total_net' => $computed['total_net'], 'total_vat' => $computed['total_vat'], 'total_gross' => $computed['total_gross'],
            'vat_breakdown' => $computed['vat_breakdown'], 'payments' => $payments, 'cash_given' => $cashGiven, 'change_given' => $change,
            'seller' => DocumentPresenter::seller($store),
            'buyer' => $customer ? ['name' => $customer->display_name, 'vat_number' => $customer->vat_number] : null,
            'user_id' => $user->id, 'previous_hash' => $previous, 'hash' => str_repeat('0', 64),
        ]);
        // Le hash couvre les lignes : calculé avant l'écriture (le ticket est figé dès son insertion).
        $lines = collect($prepared)->map(fn ($l, $i) => (new PosSaleLine)->forceFill($l + $computed['lines'][$i]));
        $sale->setRelation('lines', $lines);
        $sale->hash = self::saleHash($sale);
        $sale->unsetRelation('lines');
        $sale->save();
        foreach ($lines as $line) {
            $line->forceFill(['pos_sale_id' => $sale->id])->save();
        }

        return $sale->load('lines');
    }

    private function checkoutInvoice(RegisterSession $session, Store $store, array $prepared, array $payments, Customer $customer, User $user): Invoice
    {
        return DB::transaction(function () use ($session, $store, $prepared, $payments, $customer, $user) {
            $invoice = $this->invoices->createDraft(['customer_id' => $customer->id, 'price_mode' => 'gross', 'title' => 'Vente au comptoir'], array_map(fn ($l) => [
                'product_id' => $l['product_id'], 'product_type' => $l['product_type'], 'description' => $l['description'], 'quantity' => $l['quantity'],
                'unit_price' => $l['unit_price'], 'discount_percent' => $l['discount_percent'], 'vat_code' => $l['vat_code'],
            ], $prepared), $store, $user);
            $invoice = $this->invoices->issue($invoice, $user);
            // Ordre : points d'abord (plafonnés aux articles payables en points), puis le reste.
            usort($payments, fn ($a, $b) => ($b['method'] === 'points') <=> ($a['method'] === 'points'));
            foreach ($payments as $p) {
                $payment = $this->invoices->addPayment($invoice, ['amount' => $p['amount'], 'method' => $p['method'], 'reference' => 'Caisse'], $user);
                $payment->forceFill(['register_session_id' => $session->id])->saveQuietly();
            }

            return $invoice->refresh();
        });
    }

    private function prepareLines(Store $store, array $lines): array
    {
        if (! $lines) {
            throw ValidationException::withMessages(['lines' => 'Le panier est vide.']);
        }
        $rates = VatRates::for($store);
        $charges = (bool) $store->vat_subject;
        $products = Product::whereIn('id', collect($lines)->pluck('product_id')->filter())->where('is_active', true)->get()->keyBy('id');
        $prepared = [];
        foreach (array_values($lines) as $i => $line) {
            $product = ! empty($line['product_id']) ? $products->get($line['product_id']) : null;
            if (! empty($line['product_id']) && ! $product) {
                throw ValidationException::withMessages(["lines.$i.product_id" => 'Article introuvable ou inactif.']);
            }
            $vatCode = $product?->vat_code ?? ($line['vat_code'] ?? 'standard');
            if (! isset($rates[$vatCode])) {
                throw ValidationException::withMessages(["lines.$i.vat_code" => 'Taux de TVA inconnu.']);
            }
            $qty = (float) ($line['quantity'] ?? 1);
            if ($qty <= 0 || $qty > 9999) {
                throw ValidationException::withMessages(["lines.$i.quantity" => 'Quantité invalide.']);
            }
            $description = trim((string) ($line['description'] ?? $product?->name ?? ''));
            if ($description === '') {
                throw ValidationException::withMessages(["lines.$i.description" => 'Désignation obligatoire.']);
            }
            $margin = $charges && $product?->isMargin();
            $prepared[] = [
                'position' => $i, 'product_id' => $product?->id, 'refunded_line_id' => null, 'product_type' => $product?->type ?? 'goods',
                'description' => mb_substr($description, 0, 255), 'quantity' => (string) $qty,
                'unit_price' => (string) ($line['unit_price'] ?? $product?->price ?? 0),
                'discount_percent' => (string) min(100, max(0, (float) ($line['discount_percent'] ?? 0))),
                'vat_code' => $vatCode, 'vat_rate' => $charges ? $rates[$vatCode]['rate'] : '0.00',
                'vat_scheme' => $margin ? 'margin' : 'normal', 'unit_cost' => $margin ? $product->getRawOriginal('cost_price') : null,
            ];
        }

        return $prepared;
    }

    /** @return array{0: list<array{method: string, label: string, amount: string}>, 1: ?string, 2: ?string} */
    private function preparePayments(Store $store, array $payments, BigDecimal $total, ?Customer $customer, mixed $cashGiven): array
    {
        $methods = self::methods($store, (bool) $customer);
        $sum = BigDecimal::zero();
        $out = [];
        foreach ($payments as $p) {
            $amount = BigDecimal::of(self::money($p['amount'] ?? 0));
            if ($amount->isZero()) {
                continue;
            }
            if (! isset($methods[$p['method'] ?? '']) || $amount->isNegative()) {
                throw ValidationException::withMessages(['payments' => 'Moyen de paiement non disponible.']);
            }
            $out[] = ['method' => $p['method'], 'label' => $methods[$p['method']], 'amount' => (string) $amount];
            $sum = $sum->plus($amount);
        }
        if (! $sum->isEqualTo($total)) {
            throw ValidationException::withMessages(['payments' => 'Le total des paiements ('.number_format((float) (string) $sum, 2, ',', ' ').' €) doit être égal au total à payer ('.number_format((float) (string) $total, 2, ',', ' ').' €).']);
        }
        $cash = collect($out)->where('method', 'cash')->reduce(fn ($c, $p) => $c->plus($p['amount']), BigDecimal::zero());
        $limit = $store->country()->cashPaymentLimit();
        if ($limit !== null && $cash->isGreaterThan((string) $limit)) {
            throw ValidationException::withMessages(['payments' => 'Paiement en espèces limité par la loi à '.number_format((float) $limit, 0, ',', ' ').' €.']);
        }
        $given = $change = null;
        if ($cash->isPositive() && $cashGiven !== null && $cashGiven !== '') {
            $g = BigDecimal::of(self::money($cashGiven));
            if ($g->isLessThan($cash)) {
                throw ValidationException::withMessages(['cash_given' => 'Le montant reçu est inférieur au montant en espèces.']);
            }
            $given = (string) $g;
            $change = (string) $g->minus($cash);
        }

        return [$out, $given, $change];
    }

    private function assertOpen(RegisterSession $session): void
    {
        if (! $session->isOpen()) {
            throw ValidationException::withMessages(['session' => 'La caisse est clôturée : ouvrez une nouvelle session.']);
        }
    }

    public static function money(mixed $value): string
    {
        return (string) BigDecimal::of(is_numeric($value) ? (string) $value : '0')->toScale(2, RoundingMode::HalfUp);
    }

    private static function dec(mixed $value, int $scale): string
    {
        return (string) BigDecimal::of((string) $value)->toScale($scale, RoundingMode::HalfUp);
    }

    private static function digest(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
