<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only('search');

        return Inertia::render('Inventory/Suppliers/Index', [
            'suppliers' => Supplier::query()->search($filters['search'] ?? null)
                ->withCount(['products', 'purchaseOrders as open_orders_count' => fn ($q) => $q->whereIn('status', ['ordered', 'partial'])])
                ->orderBy('name')->paginate(50)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function show(Supplier $supplier): Response
    {
        return Inertia::render('Inventory/Suppliers/Show', [
            'supplier' => $supplier,
            'orders' => PurchaseOrder::where('supplier_id', $supplier->id)->latest('id')->limit(50)->get()
                ->map(fn (PurchaseOrder $o) => $o->only('id', 'number', 'status', 'total_net') + [
                    'ordered_at' => $o->ordered_at?->toDateString(), 'expected_at' => $o->expected_at?->toDateString(), 'late' => $o->isLate(),
                ]),
            'products' => $supplier->products()->orderBy('name')->limit(200)->get(['id', 'name', 'sku', 'supplier_sku']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Supplier::create($this->validated($request));

        return $request->boolean('stay') ? back()->with('success', 'Fournisseur ajouté.') : redirect()->route('suppliers.show', $supplier)->with('success', 'Fournisseur ajouté.');
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($this->validated($request));

        return back()->with('success', 'Fournisseur enregistré.');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        abort_if(PurchaseOrder::where('supplier_id', $supplier->id)->whereIn('status', ['draft', 'ordered', 'partial'])->exists(), 422, 'Ce fournisseur a des commandes en cours.');
        $supplier->delete();

        return redirect()->route('suppliers.index')->with('success', "Fournisseur « {$supplier->name} » supprimé.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url', 'max:255'],
            'vat_number' => ['nullable', 'string', 'max:30'],
            'street' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:120'],
            'country_code' => ['required', 'string', 'size:2'],
            'customer_account' => ['nullable', 'string', 'max:60'],
            'payment_terms_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['boolean'],
        ]);
    }
}
