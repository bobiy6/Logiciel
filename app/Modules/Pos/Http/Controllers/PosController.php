<?php

namespace App\Modules\Pos\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Pos\Models\CashMovement;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\PosSaleLine;
use App\Modules\Pos\Models\Register;
use App\Modules\Pos\Models\RegisterSession;
use App\Modules\Pos\Services\PosService;
use App\Modules\Pos\Support\PosContext;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Support\VatRates;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Écran de caisse, ouverture / clôture, encaissement, remboursements, rapports X et Z. */
class PosController extends Controller
{
    public function terminal(Request $request, TenantContext $context, PosService $pos, FeatureManager $features): Response|RedirectResponse
    {
        $store = $context->store() ?? abort(409, 'Choisissez un magasin actif.');
        if (! Register::forCurrentStore()->exists()) {
            Register::create(['store_id' => $store->id, 'name' => 'Caisse principale']);
        }
        $register = PosContext::register($request);
        $session = PosContext::session($register);

        $top = PosSaleLine::query()->join('pos_sales', 'pos_sales.id', '=', 'pos_sale_lines.pos_sale_id')
            ->where('pos_sales.store_id', $store->id)->where('pos_sales.issued_at', '>=', now()->subDays(90))->whereNotNull('product_id')
            ->groupBy('product_id')->orderByRaw('sum(pos_sale_lines.quantity) desc')->limit(12)->pluck('product_id');
        $quick = Product::where('is_active', true)->whereIn('id', $top)->get();
        if ($quick->count() < 12) {
            $quick = $quick->concat(Product::where('is_active', true)->whereNotIn('id', $quick->pluck('id'))
                ->where(fn ($q) => $q->where('category', 'Accessoires')->orWhereNotNull('points_credit')->orWhere('type', 'service'))
                ->orderBy('name')->limit(12 - $quick->count())->get());
        }

        return Inertia::render('Pos/Terminal', [
            'registers' => Register::forCurrentStore()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'register' => $register?->only('id', 'name'),
            'session' => $session ? [
                'id' => $session->id, 'opened_at' => $session->opened_at->toDateTimeString(), 'opened_by' => $session->opener?->name,
                'opening_float' => (string) $session->opening_float, 'report' => $pos->report($session),
            ] : null,
            'quick' => $quick->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'price' => (string) $p->price, 'vat_code' => $p->vat_code, 'type' => $p->type, 'points' => $p->points_credit ? (float) $p->points_credit : null])->values(),
            'methods' => PosService::methods($store, false),
            'methodsWithCustomer' => PosService::methods($store, true),
            'vatCodes' => VatRates::options($store),
            'cashLimit' => $store->country()->cashPaymentLimit(),
            'pointsEnabled' => $features->enabled('points'),
            'lastSale' => $session ? PosSale::where('register_session_id', $session->id)->latest('id')->first(['id', 'number', 'total_gross', 'change_given']) : null,
        ]);
    }

    public function selectRegister(Request $request): RedirectResponse
    {
        $register = Register::forCurrentStore()->findOrFail($request->integer('register_id'));
        $request->session()->put('pos.register_id', $register->id);

        return back();
    }

    public function open(Request $request, PosService $pos): RedirectResponse
    {
        $data = $request->validate(['register_id' => ['required', 'integer'], 'opening_float' => ['required', 'numeric', 'min:0', 'max:100000']]);
        $register = Register::forCurrentStore()->findOrFail($data['register_id']);
        $pos->open($register, $data['opening_float'], $request->user());
        $request->session()->put('pos.register_id', $register->id);

        return back()->with('success', "Caisse « {$register->name} » ouverte.");
    }

    public function checkout(Request $request, PosService $pos): RedirectResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'document' => ['required', 'in:receipt,invoice'],
            'cash_given' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.vat_code' => ['nullable', 'string', 'max:30'],
            'payments' => ['required', 'array', 'min:1', 'max:6'],
            'payments.*.method' => ['required', 'string'],
            'payments.*.amount' => ['required', 'numeric', 'min:0'],
        ]);
        $session = RegisterSession::forCurrentStore()->findOrFail($data['session_id']);
        $customer = ! empty($data['customer_id']) ? Customer::findOrFail($data['customer_id']) : null;
        $result = $pos->checkout($session, $data['lines'], $data['payments'], $customer, $request->user(), ['cash_given' => $data['cash_given'] ?? null, 'document' => $data['document']]);

        if ($result instanceof Invoice) {
            return redirect()->route('invoices.show', $result)->with('success', "Vente encaissée : facture {$result->number}.");
        }

        return redirect()->route('pos.terminal')->with('success', "Vente {$result->number} encaissée.")->with('pos_receipt', $result->id);
    }

    public function cashMovement(Request $request, RegisterSession $session, PosService $pos): RedirectResponse
    {
        $data = $request->validate(['type' => ['required', 'in:in,out'], 'amount' => ['required', 'numeric', 'gt:0', 'max:100000'], 'reason' => ['required', 'string', 'max:255']]);
        $pos->cashMovement($session, $data['type'], $data['amount'], $data['reason'], $request->user());

        return back()->with('success', $data['type'] === 'in' ? 'Entrée d\'espèces enregistrée.' : 'Sortie d\'espèces enregistrée.');
    }

    public function sessions(Request $request): Response
    {
        return Inertia::render('Pos/Sessions/Index', [
            'sessions' => RegisterSession::forCurrentStore()->with(['register:id,name', 'opener:id,name', 'closer:id,name'])->latest('opened_at')->paginate(30)
                ->through(fn (RegisterSession $s) => $s->only('id', 'number', 'status', 'opening_float', 'expected_cash', 'counted_cash', 'cash_difference', 'total_gross', 'grand_total') + [
                    'register' => $s->register?->name, 'opened_at' => $s->opened_at->toDateTimeString(), 'closed_at' => $s->closed_at?->toDateTimeString(),
                    'opened_by' => $s->opener?->name, 'closed_by' => $s->closer?->name,
                ]),
            'registers' => Register::forCurrentStore()->withCount(['sessions as open_count' => fn ($q) => $q->where('status', 'open')])->orderBy('name')->get(['id', 'name', 'is_active']),
            'canManage' => $request->user()->can('pos.manage'),
        ]);
    }

    public function session(RegisterSession $session, PosService $pos): Response
    {
        $session->load(['register:id,name', 'opener:id,name', 'closer:id,name']);

        return Inertia::render('Pos/Sessions/Show', [
            'session' => $this->presentSession($session),
            'report' => $pos->report($session),
            'sales' => PosSale::where('register_session_id', $session->id)->with('customer')->latest('id')->get()
                ->map(fn (PosSale $s) => ['id' => $s->id, 'number' => $s->number, 'type' => $s->type, 'issued_at' => $s->issued_at->toDateTimeString(), 'total_gross' => (string) $s->total_gross, 'customer' => $s->customer?->display_name, 'payments' => $s->payments]),
            'movements' => CashMovement::where('register_session_id', $session->id)->with('user:id,name')->latest('id')->get()
                ->map(fn (CashMovement $m) => ['id' => $m->id, 'type' => $m->type, 'amount' => (string) $m->amount, 'reason' => $m->reason, 'user' => $m->user?->name, 'created_at' => $m->created_at->toDateTimeString()]),
        ]);
    }

    public function close(Request $request, RegisterSession $session, PosService $pos): RedirectResponse
    {
        $data = $request->validate(['counted_cash' => ['required', 'numeric', 'min:0', 'max:1000000'], 'closing_notes' => ['nullable', 'string', 'max:1000']]);
        $closed = $pos->close($session, $data['counted_cash'], $data['closing_notes'] ?? null, $request->user());

        return redirect()->route('pos.sessions.show', $closed)->with('success', "Caisse clôturée : rapport {$closed->number}.");
    }

    public function printSession(RegisterSession $session, PosService $pos): Response
    {
        $session->load(['register:id,name', 'opener:id,name', 'closer:id,name', 'store']);

        return Inertia::render('Pos/Sessions/Print', ['session' => $this->presentSession($session), 'report' => $pos->report($session), 'store' => $session->store->only('name', 'street', 'postal_code', 'city', 'vat_number')]);
    }

    public function sales(Request $request): Response
    {
        $search = trim((string) $request->query('search'));

        return Inertia::render('Pos/Sales/Index', [
            'sales' => PosSale::forCurrentStore()->search($search ?: null)->with(['customer', 'register:id,name', 'user:id,name'])->latest('id')->paginate(40)->withQueryString()
                ->through(fn (PosSale $s) => ['id' => $s->id, 'number' => $s->number, 'type' => $s->type, 'issued_at' => $s->issued_at->toDateTimeString(), 'total_gross' => (string) $s->total_gross,
                    'customer' => $s->customer?->display_name, 'register' => $s->register?->name, 'user' => $s->user?->name, 'methods' => collect($s->payments)->pluck('label')->join(', ')]),
            'filters' => ['search' => $search],
        ]);
    }

    public function show(Request $request, PosSale $sale): Response
    {
        $sale->load(['lines', 'customer', 'user:id,name', 'register:id,name', 'refundedSale:id,number', 'refunds:id,number,refunded_sale_id,total_gross']);
        $refunded = PosSaleLine::whereIn('pos_sale_id', $sale->refunds->pluck('id'))->whereNotNull('refunded_line_id')->selectRaw('refunded_line_id, sum(quantity) as qty')->groupBy('refunded_line_id')->pluck('qty', 'refunded_line_id');
        $register = PosContext::register($request);
        $open = PosContext::session($register);

        return Inertia::render('Pos/Sales/Show', [
            'sale' => $this->presentSale($sale) + [
                'refunded_sale' => $sale->refundedSale?->only('id', 'number'),
                'refunds' => $sale->refunds->map(fn ($r) => $r->only('id', 'number', 'total_gross'))->all(),
                'customer_id' => $sale->customer_id, 'register' => $sale->register?->name, 'user' => $sale->user?->name, 'hash' => $sale->hash,
            ],
            'refundable' => $sale->isRefund() ? [] : $sale->lines->map(fn ($l) => ['id' => $l->id, 'left' => (float) $l->quantity + (float) ($refunded[$l->id] ?? 0)])->filter(fn ($l) => $l['left'] > 0.0005)->values(),
            'openSession' => $open?->only('id'),
            'methods' => PosService::methods($sale->store, (bool) $sale->customer_id),
        ]);
    }

    public function refund(Request $request, PosSale $sale, PosService $pos): RedirectResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'integer'], 'method' => ['required', 'string'], 'reason' => ['required', 'string', 'max:255'],
            'quantities' => ['required', 'array'], 'quantities.*' => ['nullable', 'numeric', 'min:0'],
        ], ['reason.required' => 'Indiquez le motif du remboursement.']);
        $session = RegisterSession::forCurrentStore()->findOrFail($data['session_id']);
        $refund = $pos->refund($sale, $session, $data['quantities'], $data['method'], $request->user(), $data['reason']);

        return redirect()->route('pos.sales.show', $refund)->with('success', "Remboursement {$refund->number} enregistré.");
    }

    public function print(PosSale $sale, PosService $pos): Response
    {
        $sale = $pos->reprint($sale->load(['lines', 'customer', 'user:id,name', 'store']));

        $country = $sale->store->country();
        $margin = collect($sale->vat_breakdown)->contains(fn ($r) => $r['margin'] ?? false);

        return Inertia::render('Pos/Sales/Print', ['sale' => $this->presentSale($sale) + [
            'mentions' => array_values(array_filter([$margin ? 'M : '.$country->marginSchemeMention() : null, ...$country->posReceiptMentions()])), 'user' => $sale->user?->name, 'duplicate' => $sale->print_count > 1, 'copy' => $sale->print_count, 'hash' => substr($sale->hash, 0, 16)]]);
    }

    public function storeRegister(Request $request, TenantContext $context): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80']]);
        Register::create(['store_id' => $context->storeId(), 'name' => $data['name']]);

        return back()->with('success', 'Caisse ajoutée.');
    }

    public function updateRegister(Request $request, Register $register): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'is_active' => ['boolean']]);
        abort_if(! ($data['is_active'] ?? true) && $register->openSession()->exists(), 422, 'Clôturez la caisse avant de la désactiver.');
        $register->update($data);

        return back()->with('success', 'Caisse enregistrée.');
    }

    /** Archive des tickets d'une période : CSV avec empreintes et empreinte globale du fichier. */
    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        $audit->log('pos.exported', null, null, ['from' => $from, 'to' => $to]);

        return response()->streamDownload(function () use ($from, $to) {
            $out = fopen('php://output', 'w');
            $ctx = hash_init('sha256');
            $write = function (array $row) use ($out, $ctx) {
                $line = implode(';', array_map(fn ($v) => '"'.str_replace('"', '""', (string) $v).'"', $row))."\n";
                hash_update($ctx, $line);
                fwrite($out, $line);
            };
            $write(['Numéro', 'Type', 'Date', 'Caisse', 'Client', 'HTVA', 'TVA', 'TVAC', 'Paiements', 'Empreinte', 'Empreinte précédente']);
            PosSale::forCurrentStore()->whereBetween('issued_at', [$from.' 00:00:00', $to.' 23:59:59'])->with(['customer', 'register'])->orderBy('id')
                ->each(fn (PosSale $s) => $write([$s->number, $s->type === 'refund' ? 'Remboursement' : 'Vente', $s->issued_at->format('Y-m-d H:i:s'), $s->register?->name,
                    $s->customer?->display_name, $s->total_net, $s->total_vat, $s->total_gross,
                    collect($s->payments)->map(fn ($p) => $p['label'].' '.$p['amount'])->join(' + '), $s->hash, $s->previous_hash]));
            fwrite($out, '# SHA-256 du contenu ci-dessus : '.hash_final($ctx)."\n");
            fclose($out);
        }, "caisse-{$from}-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function presentSession(RegisterSession $s): array
    {
        return $s->only('id', 'number', 'status', 'opening_float', 'expected_cash', 'counted_cash', 'cash_difference', 'total_gross', 'grand_total', 'closing_notes', 'hash') + [
            'register' => $s->register?->name, 'opened_at' => $s->opened_at->toDateTimeString(), 'closed_at' => $s->closed_at?->toDateTimeString(),
            'opened_by' => $s->opener?->name, 'closed_by' => $s->closer?->name,
        ];
    }

    private function presentSale(PosSale $sale): array
    {
        return [
            'id' => $sale->id, 'number' => $sale->number, 'type' => $sale->type, 'issued_at' => $sale->issued_at->toDateTimeString(),
            'total_net' => (string) $sale->total_net, 'total_vat' => (string) $sale->total_vat, 'total_gross' => (string) $sale->total_gross,
            'vat_breakdown' => collect($sale->vat_breakdown)->reject(fn ($r) => $r['margin'] ?? false)->values()->all(),
            'has_margin' => collect($sale->vat_breakdown)->contains(fn ($r) => $r['margin'] ?? false),
            'payments' => $sale->payments, 'cash_given' => $sale->cash_given, 'change_given' => $sale->change_given,
            'seller' => $sale->seller, 'buyer' => $sale->buyer, 'customer' => $sale->customer ? ['id' => $sale->customer->id, 'name' => $sale->customer->display_name] : null,
            'lines' => $sale->lines->map(fn ($l) => ['id' => $l->id, 'description' => $l->description, 'quantity' => (string) $l->quantity, 'unit_price' => (string) $l->unit_price,
                'discount_percent' => (string) $l->discount_percent, 'vat_rate' => (string) $l->vat_rate, 'margin' => $l->vat_scheme === 'margin', 'total' => (string) $l->total])->all(),
        ];
    }
}
