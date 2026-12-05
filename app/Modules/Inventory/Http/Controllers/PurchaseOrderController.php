<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\PurchaseOrderLine;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Inventory\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $store = StockController::store();
        $filters = $request->only('search', 'status', 'supplier');
        $search = trim((string) ($filters['search'] ?? ''));

        $orders = PurchaseOrder::with('supplier:id,name')->withCount('lines')->where('store_id', $store->id)
            ->when($filters['status'] ?? null, fn ($q, $s) => $s === 'open' ? $q->open() : $q->where('status', $s))
            ->when($filters['supplier'] ?? null, fn ($q, $s) => $q->where('supplier_id', $s))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('number ILIKE ?', ["%{$search}%"])->orWhereRaw('supplier_reference ILIKE ?', ["%{$search}%"])))
            ->latest('id')->paginate(30)->withQueryString()
            ->through(fn (PurchaseOrder $o) => $o->only('id', 'number', 'status', 'total_net', 'supplier_reference', 'lines_count') + [
                'supplier' => $o->supplier?->name, 'ordered_at' => $o->ordered_at?->toDateString(),
                'expected_at' => $o->expected_at?->toDateString(), 'late' => $o->isLate(),
            ]);

        return Inertia::render('Inventory/Purchases/Index', [
            'orders' => $orders,
            'filters' => $filters,
            'statuses' => PurchaseOrder::STATUSES,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'stats' => [
                'drafts' => PurchaseOrder::where('store_id', $store->id)->where('status', 'draft')->count(),
                'open' => PurchaseOrder::where('store_id', $store->id)->open()->count(),
                'late' => PurchaseOrder::where('store_id', $store->id)->open()->whereDate('expected_at', '<', now()->toDateString())->count(),
                'open_value' => (float) PurchaseOrder::where('store_id', $store->id)->open()->sum('total_net'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Inventory/Purchases/Form', [
            'order' => null,
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name', 'lead_time_days']),
            'preset' => ['supplier_id' => $request->integer('supplier') ?: null],
        ]);
    }

    public function store(Request $request, PurchaseService $purchases): RedirectResponse
    {
        $data = $this->validated($request);
        $order = $purchases->create($data, $data['lines'] ?? [], StockController::store(), $request->user());
        if ($request->boolean('order')) {
            $purchases->markOrdered($order, $request->user());
        }

        return redirect()->route('purchases.show', $order)->with('success', "Commande {$order->number} enregistrée.");
    }

    public function show(Request $request, PurchaseOrder $order): Response
    {
        $this->authorizeStore($request, $order);
        $order->load(['supplier', 'lines.product:id,name,sku', 'lines.ticketParts.ticket:id,number', 'receipts.user:id,name', 'creator:id,name']);

        return Inertia::render('Inventory/Purchases/Show', [
            'order' => $order->only('id', 'number', 'status', 'total_net', 'supplier_reference', 'notes') + [
                'expected_at' => $order->expected_at?->toDateString(), 'ordered_at' => $order->ordered_at?->toIso8601String(),
                'received_at' => $order->received_at?->toIso8601String(), 'late' => $order->isLate(), 'creator' => $order->creator?->name,
                'supplier' => $order->supplier->only('id', 'name', 'email', 'phone', 'customer_account', 'contact_name'),
            ],
            'lines' => $order->lines->map(fn (PurchaseOrderLine $l) => [
                'id' => $l->id, 'description' => $l->description, 'supplier_sku' => $l->supplier_sku,
                'product' => $l->product?->only('id', 'name', 'sku'),
                'quantity' => (float) $l->quantity, 'quantity_received' => (float) $l->quantity_received, 'remaining' => $l->remaining(),
                'unit_cost' => (string) $l->unit_cost, 'total' => round((float) $l->quantity * (float) $l->unit_cost, 2),
                'tickets' => $l->ticketParts->map(fn (TicketPart $p) => ['id' => $p->ticket_id, 'number' => $p->ticket?->number, 'status' => $p->status])->values(),
            ]),
            'receipts' => $order->receipts->map(fn ($r) => [
                'id' => $r->id, 'delivery_note' => $r->delivery_note, 'lines' => $r->lines, 'user' => $r->user?->name, 'created_at' => $r->created_at->toIso8601String(),
            ]),
            'statuses' => PurchaseOrder::STATUSES,
        ]);
    }

    public function edit(Request $request, PurchaseOrder $order): Response
    {
        $this->authorizeStore($request, $order);
        abort_unless($order->isDraft(), 403, 'Seule une commande brouillon peut être modifiée.');
        $order->load('lines.product:id,name,sku');

        return Inertia::render('Inventory/Purchases/Form', [
            'order' => $order->only('id', 'number', 'supplier_id', 'supplier_reference', 'notes') + [
                'expected_at' => $order->expected_at?->toDateString(),
                'lines' => $order->lines->map(fn (PurchaseOrderLine $l) => [
                    'id' => $l->id, 'product_id' => $l->product_id, 'product' => $l->product?->only('id', 'name', 'sku'),
                    'description' => $l->description, 'supplier_sku' => $l->supplier_sku, 'quantity' => (float) $l->quantity, 'unit_cost' => (string) $l->unit_cost,
                ]),
            ],
            'suppliers' => Supplier::where('is_active', true)->orWhere('id', $order->supplier_id)->orderBy('name')->get(['id', 'name', 'lead_time_days']),
            'preset' => [],
        ]);
    }

    public function update(Request $request, PurchaseOrder $order, PurchaseService $purchases): RedirectResponse
    {
        $this->authorizeStore($request, $order);
        $data = $this->validated($request);
        $purchases->update($order, $data, $data['lines'] ?? []);
        if ($request->boolean('order')) {
            $purchases->markOrdered($order->refresh(), $request->user());
        }

        return redirect()->route('purchases.show', $order)->with('success', "Commande {$order->number} enregistrée.");
    }

    public function destroy(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->authorizeStore($request, $order);
        abort_unless($order->isDraft(), 403, 'Seule une commande brouillon peut être supprimée.');
        TicketPart::whereIn('purchase_order_line_id', $order->lines()->pluck('id'))->where('status', 'ordered')->update(['status' => 'awaiting', 'purchase_order_line_id' => null]);
        $order->delete();

        return redirect()->route('purchases.index')->with('success', "Commande {$order->number} supprimée.");
    }

    public function markOrdered(Request $request, PurchaseOrder $order, PurchaseService $purchases): RedirectResponse
    {
        $this->authorizeStore($request, $order);
        $purchases->markOrdered($order, $request->user());

        return back()->with('success', "Commande {$order->number} marquée comme envoyée au fournisseur.");
    }

    public function cancel(Request $request, PurchaseOrder $order, PurchaseService $purchases): RedirectResponse
    {
        $this->authorizeStore($request, $order);
        $purchases->cancel($order, $request->user());

        return back()->with('success', "Commande {$order->number} annulée.");
    }

    public function receive(Request $request, PurchaseOrder $order, PurchaseService $purchases): RedirectResponse
    {
        $this->authorizeStore($request, $order);
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'delivery_note' => ['nullable', 'string', 'max:80'],
        ]);
        $purchases->receive($order, $data['quantities'], $data['delivery_note'] ?? null, $request->user());
        $order->refresh();

        return back()->with('success', $order->status === 'received' ? 'Commande entièrement reçue : stock mis à jour.' : 'Réception partielle enregistrée : stock mis à jour.');
    }

    /** Bon de commande imprimable (à envoyer au fournisseur). */
    public function print(Request $request, PurchaseOrder $order): Response
    {
        $this->authorizeStore($request, $order);
        $order->load(['supplier', 'lines', 'store']);

        return Inertia::render('Inventory/Purchases/Print', [
            'order' => $order->only('number', 'status', 'total_net', 'notes', 'supplier_reference') + [
                'date' => ($order->ordered_at ?? $order->created_at)->toDateString(), 'expected_at' => $order->expected_at?->toDateString(),
            ],
            'supplier' => $order->supplier->only('name', 'contact_name', 'email', 'phone', 'street', 'postal_code', 'city', 'customer_account', 'vat_number'),
            'store' => $order->store->only('name', 'legal_name', 'street', 'postal_code', 'city', 'email', 'phone', 'vat_number'),
            'lines' => $order->lines->map(fn (PurchaseOrderLine $l) => [
                'description' => $l->description, 'supplier_sku' => $l->supplier_sku, 'quantity' => (float) $l->quantity,
                'unit_cost' => (string) $l->unit_cost, 'total' => round((float) $l->quantity * (float) $l->unit_cost, 2),
            ]),
        ]);
    }

    // ---- Suggestions de réapprovisionnement ----

    public function suggestions(Request $request, PurchaseService $purchases): Response
    {
        return Inertia::render('Inventory/Purchases/Suggestions', [
            'items' => $purchases->suggestions(StockController::store()),
        ]);
    }

    public function storeSuggestions(Request $request, PurchaseService $purchases): RedirectResponse
    {
        $org = app(TenantContext::class)->organizationId();
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('organization_id', $org)],
            'items.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999'],
        ]);
        $orders = $purchases->createFromSuggestions($data['items'], StockController::store(), $request->user());

        return redirect()->route('purchases.index', ['status' => 'draft'])->with('success', $orders->count().' commande(s) brouillon préparée(s) : '.$orders->pluck('number')->join(', ').'.');
    }

    private function validated(Request $request): array
    {
        $org = app(TenantContext::class)->organizationId();

        return $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'expected_at' => ['nullable', 'date'],
            'supplier_reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['array', 'max:300'],
            'lines.*.id' => ['nullable', 'integer'],
            'lines.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('organization_id', $org)],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.supplier_sku' => ['nullable', 'string', 'max:80'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ], ['lines.*.product_id.required' => 'Choisissez un article pour chaque ligne.']);
    }

    private function authorizeStore(Request $request, PurchaseOrder $order): void
    {
        abort_unless($request->user()->canAccessStore($order->store_id), 403);
    }
}
