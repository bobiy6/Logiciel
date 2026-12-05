<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\TicketPart;
use App\Modules\Inventory\Services\StockImporter;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Stock du magasin courant : niveaux, alertes, historique, corrections, transferts, import / export.
 */
class StockController extends Controller
{
    public static function store(): Store
    {
        return app(TenantContext::class)->store() ?? abort(409, 'Choisissez un magasin actif.');
    }

    public function index(Request $request): Response
    {
        $store = self::store();
        $filters = $request->only('search', 'view', 'category');
        $canCost = $request->user()->can('products.view_cost');

        $query = Product::query()
            ->where('products.track_stock', true)
            ->leftJoin('stock_levels as sl', fn ($j) => $j->on('sl.product_id', '=', 'products.id')->where('sl.store_id', $store->id))
            ->select('products.*', 'sl.id as level_id', 'sl.quantity', 'sl.reserved', 'sl.min_quantity', 'sl.reorder_quantity', 'sl.location')
            ->with('supplier:id,name')
            ->search($filters['search'] ?? null)
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('products.category', $c))
            ->when(($filters['view'] ?? null) === 'low', fn ($q) => $q->whereNotNull('sl.min_quantity')->whereRaw('coalesce(sl.quantity, 0) - coalesce(sl.reserved, 0) <= sl.min_quantity'))
            ->when(($filters['view'] ?? null) === 'negative', fn ($q) => $q->where('sl.quantity', '<', 0))
            ->when(($filters['view'] ?? null) === 'in_stock', fn ($q) => $q->where('sl.quantity', '>', 0))
            ->when(($filters['view'] ?? null) === 'used', fn ($q) => $q->where('products.vat_scheme', 'margin')->where('sl.quantity', '>', 0))
            // Appareil d'occasion vendu (pièce unique à 0) : masqué, il reste consultable depuis le registre des rachats.
            ->when(empty($filters['view']), fn ($q) => $q->where(fn ($w) => $w->where('products.vat_scheme', '!=', 'margin')->orWhere('sl.quantity', '>', 0)))
            ->where('products.is_active', true)
            ->orderBy('products.name');

        $items = $query->paginate(50)->withQueryString();
        $items->getCollection()->transform(fn (Product $p) => [
            'id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'barcode' => $p->barcode, 'category' => $p->category, 'brand' => $p->brand,
            'price' => (string) $p->price, 'vat_scheme' => $p->vat_scheme, 'supplier' => $p->supplier?->name,
            'quantity' => (float) $p->getAttribute('quantity'), 'reserved' => (float) $p->getAttribute('reserved'),
            'available' => (float) $p->getAttribute('quantity') - (float) $p->getAttribute('reserved'),
            'min_quantity' => $p->getAttribute('min_quantity') !== null ? (float) $p->getAttribute('min_quantity') : null,
            'reorder_quantity' => $p->getAttribute('reorder_quantity') !== null ? (float) $p->getAttribute('reorder_quantity') : null,
            'location' => $p->getAttribute('location'),
            'cost_price' => $canCost ? $p->cost_price : null,
        ]);

        $value = $canCost ? (float) DB::table('stock_levels')->join('products', 'products.id', '=', 'stock_levels.product_id')
            ->where('stock_levels.store_id', $store->id)->where('stock_levels.quantity', '>', 0)
            ->sum(DB::raw('stock_levels.quantity * coalesce(products.cost_price, 0)')) : null;

        return Inertia::render('Inventory/Stock/Index', [
            'items' => $items,
            'filters' => $filters,
            'categories' => Product::query()->where('track_stock', true)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'stats' => [
                'products' => StockLevel::where('store_id', $store->id)->where('quantity', '>', 0)->count(),
                'low' => StockLevel::where('store_id', $store->id)->whereNotNull('min_quantity')->whereRaw('quantity - reserved <= min_quantity')->count(),
                'reserved' => TicketPart::where('store_id', $store->id)->where('status', 'reserved')->count(),
                'awaiting' => TicketPart::where('store_id', $store->id)->where('status', 'awaiting')->count(),
                'value' => $value,
            ],
            'stores' => $request->user()->accessibleStores()->where('id', '!=', $store->id)->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'store' => ['id' => $store->id, 'name' => $store->name],
            'canViewCost' => $canCost,
        ]);
    }

    /** Fiche stock d'un article : niveaux par magasin, pièces réservées, historique des mouvements. */
    public function show(Request $request, Product $product): Response
    {
        $store = self::store();
        $stores = $request->user()->accessibleStores();
        $canCost = $request->user()->can('products.view_cost');

        return Inertia::render('Inventory/Stock/Show', [
            'product' => $product->only('id', 'name', 'sku', 'barcode', 'category', 'brand', 'price', 'vat_scheme', 'track_stock', 'supplier_sku')
                + ['supplier' => $product->supplier?->only('id', 'name'), 'cost_price' => $canCost ? $product->cost_price : null],
            'levels' => StockLevel::where('product_id', $product->id)->whereIn('store_id', $stores->pluck('id'))->with('store:id,name,code')->get()
                ->map(fn (StockLevel $l) => [
                    'store' => $l->store->name, 'store_id' => $l->store_id, 'quantity' => (float) $l->quantity, 'reserved' => (float) $l->reserved,
                    'available' => $l->available(), 'min_quantity' => $l->min_quantity !== null ? (float) $l->min_quantity : null,
                    'reorder_quantity' => $l->reorder_quantity !== null ? (float) $l->reorder_quantity : null, 'location' => $l->location,
                ]),
            'parts' => TicketPart::with('ticket:id,number,customer_id', 'ticket.customer')->where('product_id', $product->id)
                ->where('store_id', $store->id)->whereIn('status', TicketPart::OPEN)->latest('id')->get()
                ->map(fn (TicketPart $p) => [
                    'id' => $p->id, 'status' => $p->status, 'quantity' => (float) $p->quantity,
                    'ticket' => ['id' => $p->ticket_id, 'number' => $p->ticket?->number, 'customer' => $p->ticket?->customer?->display_name],
                ]),
            'movements' => StockMovement::with('user:id,name')->where('product_id', $product->id)->where('store_id', $store->id)
                ->latest('id')->paginate(30)->through(fn (StockMovement $m) => [
                    'id' => $m->id, 'type' => $m->type, 'label' => StockMovement::TYPES[$m->type] ?? $m->type,
                    'quantity' => (float) $m->quantity, 'balance_after' => (float) $m->balance_after, 'reference' => $m->reference,
                    'notes' => $m->notes, 'user' => $m->user?->name, 'created_at' => $m->created_at->toIso8601String(),
                    'unit_cost' => $canCost ? $m->unit_cost : null,
                ]),
            'store' => ['id' => $store->id, 'name' => $store->name],
            'stores' => $stores->where('id', '!=', $store->id)->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'canViewCost' => $canCost,
        ]);
    }

    /** Seuil d'alerte, quantité de commande, emplacement. */
    public function updateLevel(Request $request, Product $product, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'min_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'reorder_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'location' => ['nullable', 'string', 'max:60'],
        ]);
        $stock->level($product, self::store(), false)->update($data);

        return back()->with('success', 'Réglages du stock enregistrés.');
    }

    public function adjust(Request $request, Product $product, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'counted' => ['required', 'numeric', 'min:-999999', 'max:999999'],
            'reason' => ['required', 'string', 'max:255'],
        ], ['reason.required' => 'Indiquez la raison de la correction (inventaire, casse, perte…).']);
        $this->ensureTracked($product);
        $stock->adjust($product, self::store(), $data['counted'], $data['reason'], $request->user());

        return back()->with('success', 'Stock corrigé.');
    }

    public function transfer(Request $request, Product $product, StockService $stock): RedirectResponse
    {
        $data = $request->validate([
            'to_store_id' => ['required', 'integer'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $this->ensureTracked($product);
        abort_unless($request->user()->canAccessStore($data['to_store_id']), 403);
        $to = Store::findOrFail($data['to_store_id']);
        $stock->transfer($product, self::store(), $to, $data['quantity'], $request->user(), $data['notes'] ?? null);

        return back()->with('success', "Transfert vers {$to->name} enregistré.");
    }

    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        $store = self::store();
        $canCost = $request->user()->can('products.view_cost');
        $audit->log('stock.exported', null, null, ['store' => $store->code]);

        return response()->streamDownload(function () use ($store, $canCost) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_values(array_filter(['Référence', 'Code-barres', 'Nom', 'Catégorie', 'Marque', 'Fournisseur', 'Emplacement', 'Quantité', 'Réservé', 'Disponible', 'Stock minimum', 'Prix TVAC', $canCost ? "Prix d'achat HTVA" : null, $canCost ? 'Valeur' : null])), ';', '"', '');
            StockLevel::with('product.supplier')->where('store_id', $store->id)->get()->sortBy(fn ($l) => $l->product?->name)
                ->each(function (StockLevel $l) use ($out, $canCost) {
                    $p = $l->product;
                    if (! $p) {
                        return;
                    }
                    $n = fn ($v, $d = 3) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, $d, ',', ''), '0'), ',');
                    fputcsv($out, array_values(array_filter([
                        $p->sku, $p->barcode, $p->name, $p->category, $p->brand, $p->supplier?->name, $l->location,
                        $n($l->quantity), $n($l->reserved), $n($l->available()), $n($l->min_quantity), number_format((float) $p->price, 2, ',', ''),
                        $canCost ? number_format((float) $p->cost_price, 2, ',', '') : false,
                        $canCost ? number_format(max(0, (float) $l->quantity) * (float) $p->cost_price, 2, ',', '') : false,
                    ], fn ($v) => $v !== false)), ';', '"', '');
                });
            fclose($out);
        }, 'stock-'.$store->code.'-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---- Import CSV ----

    public function importForm(): Response
    {
        return Inertia::render('Inventory/Stock/Import', ['preview' => null, 'columns' => StockImporter::COLUMNS]);
    }

    public function importPreview(Request $request, StockImporter $importer, TenantContext $context): Response
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:csv,txt']]);
        $token = Str::uuid()->toString();
        $path = $request->file('file')->storeAs("imports/{$context->organizationId()}", "stock-{$token}.csv", 'local');
        $result = $importer->analyze(Storage::disk('local')->path($path));
        if ($result['columns'] === []) {
            Storage::disk('local')->delete($path);
            throw ValidationException::withMessages(['file' => 'Aucune colonne reconnue. La première ligne doit contenir les titres (Référence, Nom, Prix, Quantité…).']);
        }

        return Inertia::render('Inventory/Stock/Import', [
            'preview' => [
                'token' => $token, 'file' => $request->file('file')->getClientOriginalName(), 'columns' => $result['columns'],
                'counts' => $result['counts'], 'rows' => array_slice($result['rows'], 0, 200), 'total' => count($result['rows']),
            ],
            'columns' => StockImporter::COLUMNS,
        ]);
    }

    public function importStore(Request $request, StockImporter $importer, TenantContext $context, AuditLogger $audit): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'uuid']]);
        $path = "imports/{$context->organizationId()}/stock-{$data['token']}.csv";
        abort_unless(Storage::disk('local')->exists($path), 410, 'Fichier expiré, recommencez l\'import.');
        $counts = $importer->import(Storage::disk('local')->path($path), self::store(), $request->user());
        Storage::disk('local')->delete($path);
        $audit->log('stock.imported', null, null, $counts);

        return redirect()->route('stock.index')->with('success', "{$counts['new']} article(s) créé(s), {$counts['update']} mis à jour, {$counts['error']} ligne(s) en erreur.");
    }

    private function ensureTracked(Product $product): void
    {
        if (! $product->track_stock) {
            throw ValidationException::withMessages(['product' => 'Cet article n\'est pas suivi en stock.']);
        }
    }

    public static function storeRule(): array
    {
        return [Rule::exists('stores', 'id')->where('organization_id', app(TenantContext::class)->organizationId())];
    }
}
