<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Inventory\Models\Buyback;
use App\Modules\Inventory\Services\BuybackService;
use App\Modules\Inventory\Support\InventorySettings;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Workshop\Models\Device;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Rachats d'occasion et registre de police. */
class BuybackController extends Controller
{
    public function index(Request $request): Response
    {
        $store = StockController::store();
        $filters = $request->only('search', 'status');

        $buybacks = Buyback::with('product:id,price')->where('store_id', $store->id)
            ->search($filters['search'] ?? null)
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(30)->withQueryString()
            ->through(fn (Buyback $b) => [
                'id' => $b->id, 'number' => $b->number, 'date' => $b->purchased_at->toDateString(), 'seller_name' => $b->seller_name,
                'label' => $b->label(), 'imei' => $b->imei, 'serial_number' => $b->serial_number, 'condition' => $b->condition,
                'purchase_price' => (string) $b->purchase_price, 'resale_price' => $b->product ? (string) $b->product->price : null,
                'status' => $b->status, 'product_id' => $b->product_id,
            ]);

        return Inertia::render('Inventory/Buybacks/Index', [
            'buybacks' => $buybacks,
            'filters' => $filters,
            'conditions' => Buyback::CONDITIONS,
            'registerName' => $store->country()->buybackRegisterName(),
            'stats' => [
                'in_stock' => Buyback::where('store_id', $store->id)->where('status', 'in_stock')->count(),
                'month_count' => Buyback::where('store_id', $store->id)->where('purchased_at', '>=', now()->startOfMonth())->count(),
                'month_amount' => (float) Buyback::where('store_id', $store->id)->where('purchased_at', '>=', now()->startOfMonth())->sum('purchase_price'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $store = StockController::store();

        return Inertia::render('Inventory/Buybacks/Create', [
            'idTypes' => $store->country()->identityDocumentTypes(),
            'conditions' => Buyback::CONDITIONS,
            'deviceTypes' => Device::TYPES,
            'paymentMethods' => InvoiceService::paymentMethods($store),
            'cashLimit' => $store->country()->cashPaymentLimit(),
            'terms' => InventorySettings::get('buyback_terms'),
            'registerName' => $store->country()->buybackRegisterName(),
        ]);
    }

    public function store(Request $request, BuybackService $buybacks): RedirectResponse
    {
        $store = StockController::store();
        $org = app(TenantContext::class)->organizationId();
        $data = $request->validate([
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('organization_id', $org)],
            'seller_name' => ['required_without:customer_id', 'nullable', 'string', 'max:255'],
            'seller_address' => ['required_without:customer_id', 'nullable', 'string', 'max:500'],
            'seller_birth_date' => ['nullable', 'date', 'before:-16 years'],
            'id_type' => ['required', Rule::in(array_keys($store->country()->identityDocumentTypes()))],
            'id_number' => ['required', 'string', 'max:60'],
            'id_expires_at' => ['nullable', 'date', 'after_or_equal:today'],
            'id_photo' => ['nullable', 'image', 'max:8192'],
            'device_type' => ['nullable', Rule::in(array_keys(Device::TYPES))],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'imei' => ['nullable', 'string', 'max:30'],
            'description' => ['required', 'string', 'max:2000'],
            'condition' => ['required', Rule::in(array_keys(Buyback::CONDITIONS))],
            'accessories' => ['nullable', 'string', 'max:255'],
            'purchase_price' => ['required', 'numeric', 'gt:0', 'max:999999'],
            'resale_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'payment_method' => ['required', 'string'],
            'signature' => ['required', 'string'],
            'terms' => ['accepted'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'seller_birth_date.before' => 'Le vendeur doit être majeur (ou avoir au moins 16 ans avec accord parental).',
            'id_expires_at.after_or_equal' => 'La pièce d\'identité est expirée.',
            'signature.required' => 'La signature du vendeur est obligatoire.',
            'terms.accepted' => 'Le vendeur doit attester être le propriétaire de l\'objet.',
        ]);

        $buyback = $buybacks->create(
            collect($data)->except(['signature', 'terms', 'id_photo'])->all(), $store, $request->user(),
            $data['signature'], $request->file('id_photo'),
        );

        return redirect()->route('buybacks.show', $buyback)->with('success', "Rachat {$buyback->number} inscrit au registre. L'appareil est en stock.");
    }

    public function show(Request $request, Buyback $buyback): Response
    {
        $this->authorizeStore($request, $buyback);
        $buyback->load(['product', 'soldInvoice:id,number,type,status', 'creator:id,name', 'customer:id,first_name,last_name,company_name,type']);
        $canIdentity = $request->user()->can('buybacks.view_identity');

        return Inertia::render('Inventory/Buybacks/Show', [
            'buyback' => $buyback->only('id', 'number', 'seller_name', 'seller_address', 'id_type', 'device_type', 'brand', 'model', 'serial_number', 'imei',
                'description', 'condition', 'accessories', 'purchase_price', 'payment_method', 'status', 'notes', 'customer_id') + [
                    'label' => $buyback->label(),
                    'purchased_at' => $buyback->purchased_at->toIso8601String(),
                    'id_expires_at' => $buyback->id_expires_at?->toDateString(),
                    'has_signature' => (bool) $buyback->signature_path,
                    'has_id_photo' => (bool) $buyback->id_photo_path,
                    'creator' => $buyback->creator?->name,
                    'product' => $buyback->product?->only('id', 'name', 'sku', 'price'),
                    'sold_invoice' => $buyback->soldInvoice?->only('id', 'number'),
                    'sold_at' => $buyback->sold_at?->toIso8601String(),
                ],
            'idTypes' => $buyback->store->country()->identityDocumentTypes(),
            'conditions' => Buyback::CONDITIONS,
            'paymentMethods' => InvoiceService::paymentMethods($buyback->store),
            'previous' => BuybackService::previousFor($buyback->imei, $buyback->serial_number, $buyback->id),
            'canViewIdentity' => $canIdentity,
            'registerName' => $buyback->store->country()->buybackRegisterName(),
        ]);
    }

    /** Numéro de pièce d'identité et date de naissance : consultation journalisée. */
    public function identity(Request $request, Buyback $buyback, AuditLogger $audit)
    {
        $this->authorizeStore($request, $buyback);
        $audit->log('buybacks.identity_viewed', $buyback, null, ['number' => $buyback->number]);

        return response()->json([
            'id_number' => $buyback->id_number,
            'seller_birth_date' => $buyback->seller_birth_date?->toDateString(),
        ]);
    }

    public function file(Request $request, Buyback $buyback, string $kind, AuditLogger $audit): StreamedResponse
    {
        $this->authorizeStore($request, $buyback);
        $path = $kind === 'signature' ? $buyback->signature_path : $buyback->id_photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);
        if ($kind === 'id') {
            abort_unless($request->user()->can('buybacks.view_identity'), 403);
            $audit->log('buybacks.identity_viewed', $buyback, null, ['number' => $buyback->number, 'document' => 'photo']);
        }

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function updateNotes(Request $request, Buyback $buyback): RedirectResponse
    {
        $this->authorizeStore($request, $buyback);
        $buyback->forceFill($request->validate(['notes' => ['nullable', 'string', 'max:2000']]))->save();

        return back()->with('success', 'Note enregistrée.');
    }

    /** Fiche de rachat imprimable, signée par le vendeur (copie pour le vendeur et pour le magasin). */
    public function print(Request $request, Buyback $buyback): Response
    {
        $this->authorizeStore($request, $buyback);
        $store = $buyback->store;

        return Inertia::render('Inventory/Buybacks/Print', [
            'buyback' => $buyback->only('id', 'number', 'seller_name', 'seller_address', 'brand', 'model', 'serial_number', 'imei', 'description', 'accessories', 'purchase_price', 'payment_method', 'condition') + [
                'purchased_at' => $buyback->purchased_at->toIso8601String(),
                'id_type' => $store->country()->identityDocumentTypes()[$buyback->id_type] ?? $buyback->id_type,
                'id_number_masked' => self::mask((string) $buyback->id_number),
                'has_signature' => (bool) $buyback->signature_path,
            ],
            'store' => $store->only('name', 'legal_name', 'street', 'postal_code', 'city', 'phone', 'email', 'vat_number', 'company_number'),
            'conditions' => Buyback::CONDITIONS,
            'paymentMethods' => InvoiceService::paymentMethods($store),
            'terms' => InventorySettings::get('buyback_terms'),
            'registerName' => $store->country()->buybackRegisterName(),
        ]);
    }

    /** Export du registre (livre de police) pour une période. */
    public function export(Request $request, AuditLogger $audit): StreamedResponse
    {
        $store = StockController::store();
        $data = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $from = $data['from'] ?? now()->startOfYear()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        $withIdentity = $request->user()->can('buybacks.view_identity');
        $audit->log('buybacks.exported', null, null, ['store' => $store->code, 'from' => $from, 'to' => $to, 'identity' => $withIdentity]);
        $types = $store->country()->identityDocumentTypes();

        return response()->streamDownload(function () use ($store, $from, $to, $withIdentity, $types) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['N°', 'Date', 'Vendeur', 'Adresse', 'Date de naissance', "Pièce d'identité", 'N° de pièce', 'Objet', 'N° de série', 'IMEI', 'État', 'Prix payé', 'Paiement', 'Revendu le', 'Facture'], ';', '"', '');
            Buyback::with('soldInvoice:id,number')->where('store_id', $store->id)
                ->whereBetween('purchased_at', [$from.' 00:00:00', $to.' 23:59:59'])->orderBy('sequence')
                ->each(function (Buyback $b) use ($out, $withIdentity, $types) {
                    fputcsv($out, [
                        $b->number, $b->purchased_at->format('d/m/Y H:i'), $b->seller_name, $b->seller_address,
                        $withIdentity ? $b->seller_birth_date?->format('d/m/Y') : '', $types[$b->id_type] ?? $b->id_type,
                        $withIdentity ? $b->id_number : self::mask((string) $b->id_number),
                        $b->label().' — '.$b->description, $b->serial_number, $b->imei, Buyback::CONDITIONS[$b->condition] ?? $b->condition,
                        number_format((float) $b->purchase_price, 2, ',', ''), $b->payment_method, $b->sold_at?->format('d/m/Y'), $b->soldInvoice?->number,
                    ], ';', '"', '');
                });
            fclose($out);
        }, 'registre-rachats-'.$store->code.'-'.$from.'-'.$to.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private static function mask(string $value): string
    {
        $len = mb_strlen($value);

        return $len <= 4 ? str_repeat('•', $len) : str_repeat('•', $len - 4).mb_substr($value, -4);
    }

    private function authorizeStore(Request $request, Buyback $buyback): void
    {
        abort_unless($request->user()->canAccessStore($buyback->store_id), 403);
    }
}
