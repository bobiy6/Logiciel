<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Models\RepairPrice;
use App\Modules\Sales\Support\VatRates;
use App\Modules\Workshop\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Catalogue (articles, pièces, main-d'œuvre) et grille de tarifs par modèle.
 */
class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only('search', 'type', 'inactive');
        $canCost = $request->user()->can('products.view_cost');

        $products = Product::query()
            ->search($filters['search'] ?? null)
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when(! ($filters['inactive'] ?? false), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->paginate(50)->withQueryString();

        $products->getCollection()->transform(fn (Product $p) => $p->toArray() + ['cost_price' => $canCost ? $p->cost_price : null]);

        return Inertia::render('Sales/Products/Index', [
            'products' => $products,
            'filters' => $filters,
            'types' => Product::TYPES,
            'vatRates' => self::vatRates(),
            'canViewCost' => $canCost,
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $canCost = $request->user()->can('products.view_cost');

        return response()->json(Product::query()->where('is_active', true)->search($request->string('q')->toString())
            ->orderBy('name')->limit(15)->get()
            ->map(fn (Product $p) => [
                'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'type' => $p->type, 'price' => (string) $p->price,
                'vat_code' => $p->vat_code, 'description' => $p->description, 'cost_price' => $canCost ? $p->cost_price : null,
            ]));
    }

    public function store(Request $request): RedirectResponse
    {
        Product::create($this->validated($request));

        return back()->with('success', 'Article ajouté au catalogue.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $this->validated($request, $product);
        if (! $request->user()->can('products.view_cost')) {
            unset($data['cost_price']);
        }
        $product->update($data);

        return back()->with('success', 'Article enregistré.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return back()->with('success', "« {$product->name} » retiré du catalogue.");
    }

    public function export(Request $request): StreamedResponse
    {
        $canCost = $request->user()->can('products.view_cost');

        return response()->streamDownload(function () use ($canCost) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_filter(['Type', 'Référence', 'Code-barres', 'Nom', 'Catégorie', 'Marque', 'Prix TVAC', 'Code TVA', $canCost ? 'Prix d\'achat HTVA' : null, 'Actif']), ';', '"', '');
            Product::orderBy('name')->each(function (Product $p) use ($out, $canCost) {
                fputcsv($out, array_values(array_filter([
                    Product::TYPES[$p->type] ?? $p->type, $p->sku, $p->barcode, $p->name, $p->category, $p->brand,
                    number_format((float) $p->price, 2, ',', ''), $p->vat_code,
                    $canCost ? number_format((float) $p->cost_price, 2, ',', '') : false, $p->is_active ? 'oui' : 'non',
                ], fn ($v) => $v !== false)), ';', '"', '');
            });
            fclose($out);
        }, 'catalogue-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---- Grille de tarifs par modèle ----

    public function prices(Request $request): Response
    {
        $filters = $request->only('search', 'brand');
        $search = trim((string) ($filters['search'] ?? ''));

        $prices = RepairPrice::query()->with('product:id,name')
            ->when($filters['brand'] ?? null, fn ($q, $b) => $q->whereRaw('lower(brand) = ?', [mb_strtolower($b)]))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('model ILIKE ?', ["%{$search}%"])->orWhereRaw('label ILIKE ?', ["%{$search}%"])->orWhereRaw('brand ILIKE ?', ["%{$search}%"])))
            ->orderBy('brand')->orderByRaw('model IS NULL desc')->orderBy('model')->orderBy('label')
            ->paginate(100)->withQueryString();

        return Inertia::render('Sales/Products/Prices', [
            'prices' => $prices,
            'filters' => $filters,
            'brands' => RepairPrice::query()->distinct()->orderBy('brand')->pluck('brand'),
            'deviceTypes' => Device::TYPES,
            'vatRates' => self::vatRates(),
        ]);
    }

    public function storePrice(Request $request): RedirectResponse
    {
        RepairPrice::create($this->validatedPrice($request));

        return back()->with('success', 'Tarif ajouté à la grille.');
    }

    public function updatePrice(Request $request, RepairPrice $repairPrice): RedirectResponse
    {
        $repairPrice->update($this->validatedPrice($request));

        return back()->with('success', 'Tarif enregistré.');
    }

    public function destroyPrice(RepairPrice $repairPrice): RedirectResponse
    {
        $repairPrice->delete();

        return back()->with('success', 'Tarif supprimé.');
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $org = app(TenantContext::class)->organizationId();

        return $request->validate([
            'type' => ['required', Rule::in(array_keys(Product::TYPES))],
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('products', 'sku')->where('organization_id', $org)->ignore($product?->id)],
            'barcode' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:2000'],
            'category' => ['nullable', 'string', 'max:80'],
            'brand' => ['nullable', 'string', 'max:80'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'vat_code' => ['required', 'string', Rule::in(array_column(self::vatRates(), 'code'))],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'is_active' => ['boolean'],
        ], ['sku.unique' => 'Cette référence existe déjà.']);
    }

    private function validatedPrice(Request $request): array
    {
        $org = app(TenantContext::class)->organizationId();

        return $request->validate([
            'device_type' => ['nullable', Rule::in(array_keys(Device::TYPES))],
            'brand' => ['required', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:120'],
            'label' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'vat_code' => ['required', 'string', Rule::in(array_column(self::vatRates(), 'code'))],
            'duration_minutes' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'is_active' => ['boolean'],
        ]);
    }

    /** Codes TVA proposés : ceux du magasin courant (les taux sont résolus par pays à la vente). */
    private static function vatRates(): array
    {
        $store = app(TenantContext::class)->store();

        return $store ? VatRates::options($store) : [['code' => 'standard', 'label' => 'Taux normal', 'rate' => '']];
    }
}
