<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Models\Store;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Product;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Support\DocumentCalculator;
use App\Modules\Sales\Support\VatRates;
use App\Modules\Sales\Support\VatRegime;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre les lignes d'un devis ou d'une facture brouillon et recalcule les totaux.
 * Le taux de TVA est toujours déterminé côté serveur (code TVA + pays du magasin + régime).
 */
class DocumentLines
{
    public const RULES = [
        'lines' => ['array', 'max:200'],
        'lines.*.product_id' => ['nullable', 'integer'],
        'lines.*.description' => ['required', 'string', 'max:2000'],
        'lines.*.quantity' => ['required', 'numeric', 'min:-99999', 'max:99999'],
        'lines.*.unit_price' => ['required', 'numeric', 'min:-9999999', 'max:9999999'],
        'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        'lines.*.vat_code' => ['required', 'string', 'max:30'],
    ];

    public function sync(Quote|Invoice $document, array $lines): void
    {
        $store = $document->store ?? Store::findOrFail($document->store_id);
        $rates = VatRates::for($store);
        $chargesVat = VatRegime::chargesVat($document->vat_regime);

        $productIds = collect($lines)->pluck('product_id')->filter()->unique();
        $products = Product::withTrashed()->whereIn('id', $productIds)->get()->keyBy('id');

        $prepared = [];
        foreach (array_values($lines) as $i => $line) {
            if (! isset($rates[$line['vat_code']])) {
                throw ValidationException::withMessages(["lines.$i.vat_code" => 'Taux de TVA inconnu pour ce magasin.']);
            }
            $product = ! empty($line['product_id']) ? $products->get($line['product_id']) : null;
            if (! empty($line['product_id']) && ! $product) {
                throw ValidationException::withMessages(["lines.$i.product_id" => 'Article introuvable.']);
            }

            $prepared[] = [
                'position' => $i,
                'product_id' => $product?->id,
                'product_type' => $product?->type ?? ($line['product_type'] ?? 'goods'),
                'description' => trim($line['description']),
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'discount_percent' => $line['discount_percent'] ?? 0,
                'vat_code' => $line['vat_code'],
                'vat_rate' => $chargesVat ? $rates[$line['vat_code']]['rate'] : '0.00',
                // Régime de la marge : uniquement pour un bien d'occasion du catalogue, en régime de TVA normal.
                'vat_scheme' => $chargesVat && $product?->isMargin() ? 'margin' : null,
                'unit_cost' => $product?->isMargin() ? $product->getRawOriginal('cost_price') : ($line['unit_cost'] ?? $product?->getRawOriginal('cost_price')),
            ];
        }

        $computed = DocumentCalculator::compute($prepared, $document->price_mode);

        $document->lines()->delete();
        foreach ($prepared as $i => $line) {
            $document->lines()->create($line + $computed['lines'][$i]);
        }

        $document->forceFill([
            'total_net' => $computed['total_net'],
            'total_vat' => $computed['total_vat'],
            'total_gross' => $computed['total_gross'],
            'vat_breakdown' => $computed['vat_breakdown'],
        ])->save();

        $document->unsetRelation('lines');
    }

    /** Lignes existantes au format d'entrée (pour copier un devis vers une facture, etc.). */
    public static function export(Quote|Invoice $document, string $sign = '+', ?string $prefix = null): array
    {
        return $document->lines->map(fn ($l) => [
            'product_id' => $l->product_id,
            'product_type' => $l->product_type,
            'description' => $prefix ? $prefix.$l->description : $l->description,
            'quantity' => $sign === '-' ? (string) (-1 * (float) $l->quantity) : (string) $l->quantity,
            'unit_price' => (string) $l->unit_price,
            'discount_percent' => (string) $l->discount_percent,
            'vat_code' => $l->vat_code,
            'unit_cost' => $l->getRawOriginal('unit_cost'),
        ])->all();
    }
}
