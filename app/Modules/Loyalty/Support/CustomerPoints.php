<?php

namespace App\Modules\Loyalty\Support;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Loyalty\Models\PointTransaction;
use App\Modules\Sales\Models\Product;
use App\Modules\Workshop\Models\Customer;

/** Carte « Points » de la fiche client. */
class CustomerPoints
{
    public static function for(User $user, Customer $customer): ?array
    {
        if (! app(FeatureManager::class)->enabled('points') || ! $user->can('points.view')) {
            return null;
        }

        return [
            'balance' => (float) $customer->points_balance,
            'value' => PointsSettings::value(),
            'transactions' => PointTransaction::with('user:id,name')->where('customer_id', $customer->id)->latest('id')->limit(30)->get()
                ->map(fn (PointTransaction $t) => self::present($t))->all(),
            'packs' => $user->can('invoices.create') ? self::packs() : [],
            'canAdjust' => $user->can('points.adjust'),
        ];
    }

    public static function packs(): array
    {
        return Product::where('is_active', true)->where('points_credit', '>', 0)->orderBy('price')->get(['id', 'name', 'price', 'points_credit'])
            ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'price' => (string) $p->price, 'points' => (float) $p->points_credit])->all();
    }

    public static function present(PointTransaction $t): array
    {
        return [
            'id' => $t->id, 'type' => $t->type, 'label' => PointTransaction::TYPES[$t->type] ?? $t->type,
            'points' => (float) $t->points, 'balance_after' => (float) $t->balance_after, 'reason' => $t->reason,
            'user' => $t->user?->name, 'created_at' => $t->created_at->toIso8601String(),
        ];
    }
}
