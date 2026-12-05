<?php

namespace App\Modules\Contracts\Services;

use App\Modules\Contracts\Models\Contract;
use App\Modules\Contracts\Models\ContractUsage;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Sequences\SequenceGenerator;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Contrats : création (numéro sans trou par magasin et par année), consommation d'heures,
 * facturation de la période, reconduction, résiliation.
 */
class ContractService
{
    public const PATTERN = '{store}-CT{year}-{n:5}';

    public function __construct(
        private readonly SequenceGenerator $sequences,
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $audit,
    ) {}

    public function create(array $data, Store $store, User $user, ?Contract $renewedFrom = null): Contract
    {
        return DB::transaction(function () use ($data, $store, $user, $renewedFrom) {
            $data = Arr::only($data, (new Contract)->getFillable());
            $starts = Carbon::parse($data['starts_on'] ?? now())->startOfDay();
            $months = (int) ($data['duration_months'] ?? 12);
            $data['starts_on'] = $starts->toDateString();
            $data['ends_on'] = isset($data['ends_on']) && $data['ends_on'] ? Carbon::parse($data['ends_on'])->toDateString() : $starts->copy()->addMonthsNoOverflow($months)->subDay()->toDateString();
            if ($data['ends_on'] < $data['starts_on']) {
                throw ValidationException::withMessages(['ends_on' => 'La fin doit suivre le début du contrat.']);
            }
            $seq = $this->sequences->next('contract', $store, (int) $starts->year, self::PATTERN);

            $contract = new Contract($data);
            $contract->forceFill([
                'store_id' => $store->id, 'number' => $seq['formatted'], 'year' => $seq['year'], 'sequence' => $seq['number'],
                'created_by' => $user->id, 'renewed_from_id' => $renewedFrom?->id, 'public_token' => Str::random(48),
            ])->save();

            return $contract->refresh();
        });
    }

    public function update(Contract $contract, array $data): Contract
    {
        if (! $contract->isActive()) {
            throw ValidationException::withMessages(['contract' => 'Seul un contrat actif peut être modifié.']);
        }
        $contract->fill(Arr::only($data, ['type', 'title', 'description', 'internal_notes', 'ends_on', 'price', 'vat_code', 'auto_renew', 'notice_days', 'included_minutes', 'duration_months']));
        if ($contract->ends_on->lt($contract->starts_on)) {
            throw ValidationException::withMessages(['ends_on' => 'La fin doit suivre le début du contrat.']);
        }
        if ($contract->isDirty('ends_on')) {
            $contract->expiry_alert_sent_at = null;
        }
        $contract->save();

        return $contract;
    }

    /** Facture brouillon de la période du contrat (prix TVAC). */
    public function invoice(Contract $contract, User $user): Invoice
    {
        if ((float) $contract->price <= 0) {
            throw ValidationException::withMessages(['price' => 'Ce contrat n\'a pas de prix.']);
        }
        $current = $contract->invoice_id ? $contract->invoice : null;
        if ($current && ! ($current->status === 'issued' && (float) $current->amount_credited >= (float) $current->total_gross - 0.001)) {
            throw ValidationException::withMessages(['contract' => 'La période est déjà facturée ('.$current->label().').']);
        }

        return DB::transaction(function () use ($contract, $user) {
            $label = Contract::TYPES[$contract->type] ?? 'Contrat';
            $invoice = $this->invoices->createDraft([
                'customer_id' => $contract->customer_id, 'title' => "{$contract->title} — {$contract->number}", 'price_mode' => 'gross',
                'supply_date' => $contract->starts_on->toDateString(),
            ], [[
                'description' => "{$label} : {$contract->title} (contrat {$contract->number}, du {$contract->starts_on->format('d/m/Y')} au {$contract->ends_on->format('d/m/Y')})"
                    .($contract->included_minutes ? ' — '.self::hours($contract->included_minutes).' incluses' : ''),
                'quantity' => 1, 'unit_price' => (string) $contract->price, 'vat_code' => $contract->vat_code, 'product_type' => 'service',
            ]], $contract->store, $user);
            $contract->forceFill(['invoice_id' => $invoice->id])->saveQuietly();
            $this->audit->log('contracts.invoiced', $contract, null, ['invoice_id' => $invoice->id]);

            return $invoice;
        });
    }

    public function addUsage(Contract $contract, int $minutes, string $description, ?User $user = null, ?Ticket $ticket = null, ?string $date = null): ContractUsage
    {
        if ($minutes <= 0) {
            throw ValidationException::withMessages(['minutes' => 'Indiquez une durée.']);
        }

        return DB::transaction(function () use ($contract, $minutes, $description, $user, $ticket, $date) {
            $locked = Contract::lockForUpdate()->findOrFail($contract->id);
            $usage = $locked->usages()->create([
                'ticket_id' => $ticket?->id, 'used_on' => $date ?? now()->toDateString(), 'minutes' => $minutes,
                'description' => $description, 'user_id' => $user?->id,
            ]);
            $locked->forceFill(['used_minutes' => $locked->used_minutes + $minutes])->saveQuietly();
            $contract->setAttribute('used_minutes', $locked->used_minutes);

            return $usage;
        });
    }

    public function deleteUsage(ContractUsage $usage): void
    {
        DB::transaction(function () use ($usage) {
            $locked = Contract::lockForUpdate()->findOrFail($usage->contract_id);
            $usage->delete();
            $locked->forceFill(['used_minutes' => max(0, $locked->used_minutes - $usage->minutes)])->saveQuietly();
            $this->audit->log('contracts.usage_deleted', $locked, ['minutes' => $usage->minutes, 'description' => $usage->description]);
        });
    }

    /** Reconduction : nouveau contrat pour la période suivante, l'ancien est marqué « renouvelé ». */
    public function renew(Contract $contract, ?User $user = null): Contract
    {
        if (! in_array($contract->status, ['active', 'expired'], true)) {
            throw ValidationException::withMessages(['contract' => 'Ce contrat ne peut plus être renouvelé.']);
        }
        $user ??= $contract->creator ?? User::query()->where('organization_id', $contract->organization_id)->orderBy('id')->firstOrFail();

        return DB::transaction(function () use ($contract, $user) {
            $next = $this->create([
                'customer_id' => $contract->customer_id, 'type' => $contract->type, 'title' => $contract->title,
                'description' => $contract->description, 'internal_notes' => $contract->internal_notes,
                'starts_on' => $contract->ends_on->copy()->addDay()->toDateString(), 'duration_months' => $contract->duration_months,
                'price' => $contract->price, 'vat_code' => $contract->vat_code, 'auto_renew' => $contract->auto_renew,
                'notice_days' => $contract->notice_days, 'included_minutes' => $contract->included_minutes,
            ], $contract->store, $user, $contract);
            $contract->forceFill(['status' => 'renewed'])->save();
            $this->audit->log('contracts.renewed', $contract, null, ['new_contract' => $next->number]);

            return $next;
        });
    }

    public function cancel(Contract $contract, string $reason): Contract
    {
        if (! $contract->isActive()) {
            throw ValidationException::withMessages(['contract' => 'Ce contrat n\'est plus actif.']);
        }
        $contract->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => $reason, 'auto_renew' => false])->save();

        return $contract;
    }

    public static function hours(?int $minutes): string
    {
        if ($minutes === null) {
            return 'illimité';
        }
        $h = intdiv(abs($minutes), 60);
        $m = abs($minutes) % 60;

        return ($minutes < 0 ? '-' : '').$h.' h'.($m ? sprintf('%02d', $m) : '');
    }
}
