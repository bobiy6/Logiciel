<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Buyback;
use App\Modules\Inventory\Support\InventorySettings;
use App\Modules\Sales\Models\Product;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Étiquettes code-barres (Code 128) : articles du stock, appareils d'occasion, tickets.
 * Paramètres : products=1:2,5:1 (id:quantité), buyback=ID, ticket=ID, format.
 */
class LabelController extends Controller
{
    public function show(Request $request): Response
    {
        $format = $request->string('format')->toString();
        $format = array_key_exists($format, InventorySettings::LABEL_FORMATS) ? $format : InventorySettings::get('label_format');
        $showPrice = (bool) InventorySettings::get('label_show_price');
        $labels = [];

        if ($request->filled('products')) {
            abort_unless($request->user()->can('products.view'), 403);
            $wanted = collect(explode(',', $request->string('products')->toString()))
                ->map(fn ($pair) => array_map('intval', explode(':', $pair) + [1 => 1]))
                ->filter(fn ($p) => $p[0] > 0)->take(200);
            $products = Product::whereIn('id', $wanted->pluck(0))->get()->keyBy('id');
            foreach ($wanted as [$id, $qty]) {
                if ($p = $products->get($id)) {
                    for ($i = 0; $i < max(1, min(100, $qty)); $i++) {
                        $labels[] = ['code' => $p->barcode ?: ($p->sku ?: 'P'.$p->id), 'title' => $p->name, 'subtitle' => $p->sku, 'price' => $showPrice ? (string) $p->price : null];
                    }
                }
            }
        }
        if ($request->filled('buyback')) {
            abort_unless($request->user()->can('buybacks.view'), 403);
            $b = Buyback::with('product')->findOrFail($request->integer('buyback'));
            $labels[] = [
                'code' => $b->product?->sku ?? $b->number, 'title' => $b->label().' — occasion',
                'subtitle' => $b->imei ? 'IMEI '.$b->imei : ($b->serial_number ? 'S/N '.$b->serial_number : Buyback::CONDITIONS[$b->condition] ?? ''),
                'price' => $showPrice && $b->product && (float) $b->product->price > 0 ? (string) $b->product->price : null,
            ];
        }
        if ($request->filled('ticket')) {
            abort_unless($request->user()->can('tickets.view'), 403);
            $t = Ticket::with(['customer', 'device'])->findOrFail($request->integer('ticket'));
            $labels[] = ['code' => $t->number, 'title' => $t->customer?->display_name ?? '', 'subtitle' => $t->device?->label, 'price' => null];
        }

        return Inertia::render('Inventory/Labels/Print', [
            'labels' => $labels,
            'format' => $format,
            'formats' => InventorySettings::LABEL_FORMATS,
        ]);
    }
}
