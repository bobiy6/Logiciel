<?php

namespace App\Modules\Sales\Support;

use App\Modules\Core\Models\User;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quote;
use Illuminate\Support\Facades\DB;

/** Indicateurs des ventes pour le tableau de bord (magasin courant). */
class SalesDashboard
{
    public function data(User $user): array
    {
        $data = [];

        if ($user->can('invoices.view')) {
            $month = Invoice::issued()->forCurrentStore()->where('issue_date', '>=', now()->startOfMonth()->toDateString());
            $unpaid = Invoice::unpaid()->forCurrentStore();
            $data['invoices'] = [
                'revenue_month' => round((float) (clone $month)->where('type', 'invoice')->sum('total_net') - (float) (clone $month)->where('type', 'credit_note')->sum('total_net'), 2),
                'unpaid_count' => (clone $unpaid)->count(),
                'unpaid_amount' => round((float) (clone $unpaid)->sum(DB::raw('total_gross - amount_paid - amount_credited')), 2),
                'overdue_count' => (clone $unpaid)->whereDate('due_date', '<', now()->toDateString())->count(),
                'drafts' => Invoice::forCurrentStore()->where('status', 'draft')->count(),
            ];
        }
        if ($user->can('quotes.view')) {
            $data['quotes'] = [
                'pending' => Quote::forCurrentStore()->where('status', 'sent')->count(),
                'accepted' => Quote::forCurrentStore()->where('status', 'accepted')->count(),
            ];
        }

        return $data ? ['sales' => $data] : [];
    }
}
