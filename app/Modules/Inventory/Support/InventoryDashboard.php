<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Inventory\Models\Buyback;
use App\Modules\Inventory\Models\PurchaseOrder;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\TicketPart;

/** Indicateurs du stock et des achats pour le tableau de bord (magasin courant). */
class InventoryDashboard
{
    public function data(User $user): array
    {
        $features = app(FeatureManager::class);
        $data = [];

        if ($features->enabled('stock') && $user->can('stock.view')) {
            $data['low_stock'] = StockLevel::forCurrentStore()->whereNotNull('min_quantity')
                ->whereRaw('quantity - reserved <= min_quantity')->whereHas('product', fn ($q) => $q->where('track_stock', true))->count();
            $data['awaiting_parts'] = TicketPart::forCurrentStore()->where('status', 'awaiting')->count();
        }
        if ($features->enabled('purchases') && $user->can('purchases.view')) {
            $data['open_orders'] = PurchaseOrder::forCurrentStore()->open()->count();
            $data['late_orders'] = PurchaseOrder::forCurrentStore()->open()->whereDate('expected_at', '<', now()->toDateString())->count();
        }
        if ($features->enabled('buybacks') && $user->can('buybacks.view')) {
            $data['buybacks_in_stock'] = Buyback::forCurrentStore()->where('status', 'in_stock')->count();
        }

        return $data ? ['inventory' => $data] : [];
    }
}
