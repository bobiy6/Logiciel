<?php

namespace App\Modules\Contracts\Support;

use App\Modules\Contracts\Models\Contract;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Workshop\Models\Customer;

/** Contrats d'un client pour sa fiche et ses tickets (sans notes internes). */
class CustomerContracts
{
    public static function for(?User $user, Customer $customer): ?array
    {
        if (! app(FeatureManager::class)->enabled('contracts') || ($user && ! $user->can('contracts.view'))) {
            return null;
        }

        return [
            'items' => Contract::where('customer_id', $customer->id)->latest('ends_on')->limit(20)->get()->map(fn (Contract $c) => self::present($c))->all(),
            'canCreate' => (bool) $user?->can('contracts.create'),
        ];
    }

    /** Contrats actifs proposés au rattachement d'un ticket. */
    public static function activeFor(int $customerId): array
    {
        if (! app(FeatureManager::class)->enabled('contracts')) {
            return [];
        }

        return Contract::where('customer_id', $customerId)->where('status', 'active')->orderBy('ends_on')->get()
            ->map(fn (Contract $c) => ['id' => $c->id, 'label' => "{$c->number} — {$c->title}", 'remaining' => $c->remainingMinutes()])->all();
    }

    public static function presentId(int $id): ?array
    {
        $c = Contract::find($id);

        return $c ? self::present($c) : null;
    }

    public static function present(Contract $c): array
    {
        return [
            'id' => $c->id, 'number' => $c->number, 'title' => $c->title, 'type' => $c->type, 'type_label' => Contract::TYPES[$c->type] ?? $c->type,
            'status' => $c->status, 'status_label' => Contract::STATUSES[$c->status] ?? $c->status,
            'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on->toDateString(), 'days_left' => $c->daysLeft(),
            'expiring' => $c->isExpiringSoon(), 'price' => (float) $c->price, 'auto_renew' => $c->auto_renew,
            'included_minutes' => $c->included_minutes, 'used_minutes' => $c->used_minutes, 'remaining_minutes' => $c->remainingMinutes(),
        ];
    }
}
