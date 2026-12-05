<?php

use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\Product;

require_once __DIR__.'/../Workshop/helpers.php';
require_once __DIR__.'/../Sales/helpers.php';

/** Article suivi en stock, avec une quantité initiale dans le magasin de l'organisation. */
function stockProduct(array $org, float $quantity = 0, array $attributes = []): Product
{
    return inTenant($org['organization'], function () use ($org, $quantity, $attributes) {
        app(TenantContext::class)->setStore($org['store']);
        $product = Product::create($attributes + ['name' => 'Écran iPhone 12', 'sku' => 'ECR-'.uniqid(), 'price' => 121, 'cost_price' => 50, 'track_stock' => true]);
        if ($quantity) {
            app(StockService::class)->move($product, $org['store'], 'initial', $quantity, ['unit_cost' => '50']);
        }

        return $product;
    });
}

function stockLevel(array $org, Product $product): ?StockLevel
{
    return inTenant($org['organization'], fn () => StockLevel::where('store_id', $org['store']->id)->where('product_id', $product->id)->first());
}

function supplier(array $org, array $attributes = []): Supplier
{
    return inTenant($org['organization'], fn () => Supplier::create($attributes + ['name' => 'Fournisseur Pièces', 'lead_time_days' => 3]));
}
