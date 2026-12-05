<?php

namespace App\Modules\Workshop\Support;

use App\Modules\Core\Models\User;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketStatus;

/** Indicateurs de l'atelier pour le tableau de bord. */
class WorkshopDashboard
{
    public function data(User $user): array
    {
        if (! $user->can('tickets.view')) {
            return [];
        }

        TicketStatus::ensureDefaults();
        $open = Ticket::query()->open()->forCurrentStore();

        return ['workshop' => [
            'open' => (clone $open)->count(),
            'ready' => (clone $open)->whereHas('status', fn ($q) => $q->where('is_ready', true))->count(),
            'overdue' => (clone $open)->whereDate('due_at', '<', now()->toDateString())->count(),
            'mine' => (clone $open)->where('assigned_to', $user->id)->count(),
            'today' => Ticket::query()->forCurrentStore()->whereDate('created_at', now()->toDateString())->count(),
            'by_status' => TicketStatus::query()->where('is_closed', false)->orderBy('position')
                ->withCount(['tickets' => fn ($q) => $q->open()->forCurrentStore()])
                ->get(['id', 'name', 'color'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'color' => $s->color, 'count' => $s->tickets_count]),
            'latest' => Ticket::query()->forCurrentStore()->open()->latest()->limit(6)
                ->with(['customer:id,first_name,last_name,company_name,type', 'device:id,type,brand,model', 'status:id,name,color'])
                ->get(['id', 'number', 'customer_id', 'device_id', 'status_id', 'due_at', 'created_at', 'priority']),
        ]];
    }
}
