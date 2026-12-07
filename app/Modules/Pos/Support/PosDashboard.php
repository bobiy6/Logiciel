<?php

namespace App\Modules\Pos\Support;

use App\Modules\Appointments\Models\Appointment;
use App\Modules\Contracts\Models\Contract;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Pos\Models\PosSale;
use App\Modules\Pos\Models\RegisterSession;

/** Indicateurs de la phase 5 (caisse, contrats, rendez-vous) pour le tableau de bord (magasin courant). */
class PosDashboard
{
    public function data(User $user): array
    {
        $features = app(FeatureManager::class);
        $data = [];

        if ($features->enabled('pos') && $user->can('pos.view')) {
            $data['pos_today'] = (float) PosSale::forCurrentStore()->where('issued_at', '>=', now()->startOfDay())->sum('total_gross');
            $data['pos_open_sessions'] = RegisterSession::forCurrentStore()->where('status', 'open')->count();
        }
        if ($features->enabled('contracts') && $user->can('contracts.view')) {
            $data['contracts_expiring'] = Contract::where('status', 'active')->whereBetween('ends_on', [now()->toDateString(), now()->addDays(30)->toDateString()])->count();
        }
        if ($features->enabled('appointments') && $user->can('appointments.view')) {
            $data['appointments_today'] = Appointment::forCurrentStore()->where('status', 'confirmed')
                ->whereBetween('starts_at', [now()->startOfDay(), now()->endOfDay()])->count();
            $data['appointments_list'] = Appointment::forCurrentStore()->where('status', 'confirmed')
                ->whereBetween('starts_at', [now()->startOfDay(), now()->endOfDay()])->orderBy('starts_at')->limit(6)
                ->get(['id', 'name', 'reason', 'device', 'starts_at'])
                ->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'reason' => $a->reason, 'device' => $a->device, 'time' => $a->starts_at->format('H:i')]);
        }

        return $data ? ['pos' => $data] : [];
    }
}
