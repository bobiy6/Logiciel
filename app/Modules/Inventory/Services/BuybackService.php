<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Sequences\SequenceGenerator;
use App\Modules\Inventory\Models\Buyback;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Workshop\Models\Customer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Rachat d'un appareil d'occasion : inscription au registre (numéro sans trou par magasin et par année),
 * entrée en stock d'un article unique revendu sous le régime de la marge.
 */
class BuybackService
{
    public const PATTERN = '{store}-R{year}-{n:5}';

    public function __construct(
        private readonly SequenceGenerator $sequences,
        private readonly StockService $stock,
        private readonly AuditLogger $audit,
    ) {}

    public function create(array $data, Store $store, User $user, ?string $signature = null, ?UploadedFile $idPhoto = null): Buyback
    {
        $methods = InvoiceService::paymentMethods($store);
        if (! isset($methods[$data['payment_method']])) {
            throw ValidationException::withMessages(['payment_method' => 'Moyen de paiement non disponible.']);
        }
        $limit = $store->country()->cashPaymentLimit();
        if ($data['payment_method'] === 'cash' && $limit !== null && (float) $data['purchase_price'] > (float) $limit) {
            throw ValidationException::withMessages(['purchase_price' => 'Paiement en espèces limité par la loi à '.number_format((float) $limit, 0, ',', ' ').' €.']);
        }

        return DB::transaction(function () use ($data, $store, $user, $signature, $idPhoto) {
            $customer = ! empty($data['customer_id']) ? Customer::findOrFail($data['customer_id']) : null;
            $seq = $this->sequences->next('buyback', $store, null, self::PATTERN);

            $buyback = new Buyback(array_filter(Arr::only($data, (new Buyback)->getFillable()), fn ($v) => $v !== null && $v !== '') + [
                'seller_name' => $customer?->display_name,
                'seller_address' => $customer ? trim("{$customer->street}, {$customer->postal_code} {$customer->city}", ', ') : null,
                'purchased_at' => now(),
            ]);
            $buyback->forceFill([
                'store_id' => $store->id, 'number' => $seq['formatted'], 'year' => $seq['year'], 'sequence' => $seq['number'],
                'customer_id' => $customer?->id, 'created_by' => $user->id,
            ])->save();

            $label = $buyback->label();
            $product = Product::create([
                'type' => 'goods',
                'sku' => 'OCC-'.$buyback->number,
                'name' => $label.' (occasion)',
                'description' => trim(implode("\n", array_filter([
                    Buyback::CONDITIONS[$buyback->condition] ?? null,
                    $buyback->serial_number ? 'N° de série : '.$buyback->serial_number : null,
                    $buyback->imei ? 'IMEI : '.$buyback->imei : null,
                    $buyback->accessories ? 'Accessoires : '.$buyback->accessories : null,
                ]))),
                'category' => 'Occasion',
                'brand' => $buyback->brand,
                'price' => $data['resale_price'] ?? 0,
                'vat_code' => 'standard',
                'vat_scheme' => 'margin',
                'track_stock' => true,
                'cost_price' => $buyback->purchase_price,
            ]);
            $this->stock->move($product, $store, 'buyback', 1, [
                'unit_cost' => (string) $buyback->purchase_price, 'source' => $buyback, 'reference' => 'Rachat '.$buyback->number, 'user' => $user,
            ]);

            $tracking = ['product_id' => $product->id];
            if ($signature) {
                $tracking['signature_path'] = $this->storeSignature($buyback, $signature);
            }
            if ($idPhoto) {
                $tracking['id_photo_path'] = $idPhoto->store("buybacks/{$buyback->organization_id}/{$buyback->id}", 'local');
            }
            $buyback->forceFill($tracking)->save();

            return $buyback->refresh();
        });
    }

    /** Achats antérieurs du même appareil (même IMEI ou numéro de série) : signal d'alerte. */
    public static function previousFor(?string $imei, ?string $serial, ?int $exceptId = null): array
    {
        if (! $imei && ! $serial) {
            return [];
        }

        return Buyback::query()
            ->where(fn ($q) => $q->when($imei, fn ($q) => $q->orWhere('imei', $imei))->when($serial, fn ($q) => $q->orWhere('serial_number', $serial)))
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->latest('id')->limit(10)->get(['id', 'number', 'purchased_at', 'seller_name'])
            ->map(fn (Buyback $b) => ['id' => $b->id, 'number' => $b->number, 'date' => $b->purchased_at->toDateString(), 'seller' => $b->seller_name])->all();
    }

    private function storeSignature(Buyback $buyback, string $dataUrl): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw ValidationException::withMessages(['signature' => 'Signature invalide.']);
        }
        $path = "buybacks/{$buyback->organization_id}/{$buyback->id}/signature.png";
        Storage::disk('local')->put($path, base64_decode($m[1], true));

        return $path;
    }
}
