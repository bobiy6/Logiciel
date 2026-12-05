<?php

namespace App\Modules\Sales\Support;

use App\Modules\Core\Models\User;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Quote;
use App\Modules\Workshop\Models\Ticket;

/**
 * Devis et factures liés à un ticket ou à un client (pour leurs fiches).
 */
class SalesDocuments
{
    public static function for(User $user, string $column, int $id): ?array
    {
        if (! $user->can('quotes.view') && ! $user->can('invoices.view')) {
            return null;
        }

        return [
            'quotes' => $user->can('quotes.view')
                ? Quote::where($column, $id)->latest('id')->limit(50)->get()->map(fn (Quote $q) => [
                    'id' => $q->id, 'number' => $q->number, 'status' => $q->status, 'issue_date' => $q->issue_date->toDateString(),
                    'total_gross' => (string) $q->total_gross, 'title' => $q->title,
                ])->all()
                : [],
            'invoices' => $user->can('invoices.view')
                ? Invoice::where($column, $id)->latest('id')->limit(50)->get()->map(fn (Invoice $i) => self::invoiceSummary($i))->all()
                : [],
        ];
    }

    public static function invoiceSummary(Invoice $i): array
    {
        return [
            'id' => $i->id, 'type' => $i->type, 'number' => $i->number, 'status' => $i->status, 'is_deposit' => $i->is_deposit,
            'issue_date' => $i->issue_date?->toDateString(), 'due_date' => $i->due_date?->toDateString(),
            'total_gross' => (string) $i->total_gross, 'balance' => $i->balance(), 'payment_status' => $i->payment_status,
            'is_overdue' => $i->isOverdue(), 'title' => $i->title, 'label' => $i->label(),
        ];
    }

    /** Documents visibles par le client sur le portail de suivi (jamais les brouillons). */
    public static function forPortal(Ticket $ticket): array
    {
        $features = app(FeatureManager::class);

        return [
            'quotes' => $features->enabled('quotes')
                ? Quote::where('ticket_id', $ticket->id)->whereNotIn('status', ['draft'])->latest('id')->get()->map(fn (Quote $q) => [
                    'number' => $q->number, 'status' => $q->status, 'total_gross' => (string) $q->total_gross,
                    'url' => route('portal.quote', $q->public_token),
                ])->all()
                : [],
            'invoices' => Invoice::where('ticket_id', $ticket->id)->issued()->latest('id')->get()->map(fn (Invoice $i) => [
                'label' => $i->label(), 'total_gross' => (string) $i->total_gross, 'balance' => $i->isCreditNote() ? '0.00' : $i->balance(),
                'url' => route('portal.invoice', $i->public_token),
            ])->all(),
        ];
    }
}
