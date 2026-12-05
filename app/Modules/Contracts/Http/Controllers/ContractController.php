<?php

namespace App\Modules\Contracts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contracts\Models\Contract;
use App\Modules\Contracts\Models\ContractUsage;
use App\Modules\Contracts\Services\ContractPdf;
use App\Modules\Contracts\Services\ContractService;
use App\Modules\Contracts\Support\CustomerContracts;
use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Sales\Services\CustomerMailer;
use App\Modules\Sales\Support\VatRates;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Contrats de maintenance et d'assistance. */
class ContractController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only('search', 'status');
        $status = $filters['status'] ?? 'active';

        return Inertia::render('Contracts/Index', [
            'contracts' => Contract::query()->with('customer')->search($filters['search'] ?? null)
                ->when($status === 'expiring', fn ($q) => $q->where('status', 'active')->whereDate('ends_on', '<=', now()->addDays(30)->toDateString()))
                ->when($status !== 'expiring' && $status !== 'all', fn ($q) => $q->where('status', $status))
                ->orderBy('ends_on')->paginate(30)->withQueryString()
                ->through(fn (Contract $c) => CustomerContracts::present($c) + ['customer' => ['id' => $c->customer_id, 'name' => $c->customer?->display_name]]),
            'stats' => [
                'active' => Contract::where('status', 'active')->count(),
                'expiring' => Contract::where('status', 'active')->whereDate('ends_on', '<=', now()->addDays(30)->toDateString())->count(),
                'yearly' => (float) Contract::where('status', 'active')->get(['price', 'duration_months'])->sum(fn ($c) => (float) $c->price * 12 / max(1, $c->duration_months)),
                'hours_used' => (int) ContractUsage::whereDate('used_on', '>=', now()->startOfMonth())->sum('minutes'),
            ],
            'filters' => ['search' => $filters['search'] ?? '', 'status' => $status],
            'statuses' => Contract::STATUSES,
            'types' => Contract::TYPES,
        ]);
    }

    public function create(Request $request, TenantContext $context): Response
    {
        $customer = $request->integer('customer_id') ? Customer::find($request->integer('customer_id')) : null;

        return Inertia::render('Contracts/Form', [
            'contract' => null,
            'customer' => $customer ? ['id' => $customer->id, 'display_name' => $customer->display_name] : null,
            'types' => Contract::TYPES,
            'vatCodes' => VatRates::options($context->store() ?? abort(409, 'Choisissez un magasin actif.')),
        ]);
    }

    public function store(Request $request, ContractService $contracts, TenantContext $context): RedirectResponse
    {
        $data = $this->validated($request, true);
        $contract = $contracts->create($data, $context->store() ?? abort(409, 'Choisissez un magasin actif.'), $request->user());

        return redirect()->route('contracts.show', $contract)->with('success', "Contrat {$contract->number} créé.");
    }

    public function show(Contract $contract): Response
    {
        $contract->load(['customer', 'invoice', 'renewedFrom', 'usages.user:id,name', 'usages.ticket:id,number', 'creator:id,name']);
        $next = Contract::where('renewed_from_id', $contract->id)->first(['id', 'number']);

        return Inertia::render('Contracts/Show', [
            'contract' => CustomerContracts::present($contract) + [
                'description' => $contract->description, 'internal_notes' => $contract->internal_notes, 'vat_code' => $contract->vat_code,
                'duration_months' => $contract->duration_months, 'notice_days' => $contract->notice_days, 'starts_on' => $contract->starts_on->toDateString(),
                'cancelled_at' => $contract->cancelled_at?->toDateString(), 'cancel_reason' => $contract->cancel_reason,
                'expiry_alert_sent_at' => $contract->expiry_alert_sent_at?->toDateTimeString(), 'creator' => $contract->creator?->name,
                'created_at' => $contract->created_at->toDateTimeString(),
                'customer' => ['id' => $contract->customer_id, 'name' => $contract->customer?->display_name, 'email' => $contract->customer?->email, 'phone' => $contract->customer?->phone],
                'invoice' => $contract->invoice ? ['id' => $contract->invoice->id, 'label' => $contract->invoice->label(), 'status' => $contract->invoice->status, 'payment_status' => $contract->invoice->payment_status] : null,
                'renewed_from' => $contract->renewedFrom?->only('id', 'number'),
                'renewed_to' => $next?->only('id', 'number'),
                'portal_url' => app(FeatureManager::class)->enabled('portal') ? route('portal.contract', $contract->public_token) : null,
            ],
            'usages' => $contract->usages->map(fn (ContractUsage $u) => [
                'id' => $u->id, 'used_on' => $u->used_on->toDateString(), 'minutes' => $u->minutes, 'description' => $u->description,
                'user' => $u->user?->name, 'ticket' => $u->ticket?->only('id', 'number'),
            ]),
            'tickets' => Ticket::where('contract_id', $contract->id)->with('status')->latest('id')->limit(30)->get()
                ->map(fn (Ticket $t) => ['id' => $t->id, 'number' => $t->number, 'problem' => $t->problem, 'status' => $t->status?->name, 'color' => $t->status?->color, 'closed' => (bool) $t->closed_at]),
            'types' => Contract::TYPES,
        ]);
    }

    public function edit(Contract $contract): Response
    {
        $contract->load('customer');

        return Inertia::render('Contracts/Form', [
            'contract' => $contract->only('id', 'number', 'type', 'title', 'description', 'internal_notes', 'duration_months', 'price', 'vat_code', 'auto_renew', 'notice_days', 'included_minutes')
                + ['starts_on' => $contract->starts_on->toDateString(), 'ends_on' => $contract->ends_on->toDateString()],
            'customer' => ['id' => $contract->customer_id, 'display_name' => $contract->customer?->display_name],
            'types' => Contract::TYPES,
            'vatCodes' => VatRates::options($contract->store),
        ]);
    }

    public function update(Request $request, Contract $contract, ContractService $contracts): RedirectResponse
    {
        $contracts->update($contract, $this->validated($request, false));

        return redirect()->route('contracts.show', $contract)->with('success', 'Contrat enregistré.');
    }

    public function cancel(Request $request, Contract $contract, ContractService $contracts): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.required' => 'Indiquez le motif de la résiliation.']);
        $contracts->cancel($contract, $data['reason']);

        return back()->with('success', 'Contrat résilié.');
    }

    public function renew(Request $request, Contract $contract, ContractService $contracts): RedirectResponse
    {
        $next = $contracts->renew($contract, $request->user());

        return redirect()->route('contracts.show', $next)->with('success', "Contrat renouvelé : {$next->number}.");
    }

    public function invoice(Request $request, Contract $contract, ContractService $contracts): RedirectResponse
    {
        $invoice = $contracts->invoice($contract, $request->user());

        return redirect()->route('invoices.show', $invoice)->with('success', 'Facture du contrat préparée : vérifiez-la puis émettez-la.');
    }

    public function addUsage(Request $request, Contract $contract, ContractService $contracts): RedirectResponse
    {
        abort_unless($contract->isActive(), 422, 'Ce contrat n\'est plus actif.');
        $data = $request->validate([
            'hours' => ['nullable', 'integer', 'min:0', 'max:999'],
            'minutes' => ['nullable', 'integer', 'min:0', 'max:59'],
            'description' => ['required', 'string', 'max:255'],
            'used_on' => ['nullable', 'date'],
        ]);
        $contracts->addUsage($contract, (int) ($data['hours'] ?? 0) * 60 + (int) ($data['minutes'] ?? 0), $data['description'], $request->user(), null, $data['used_on'] ?? null);

        return back()->with('success', 'Intervention imputée au contrat.');
    }

    public function deleteUsage(Contract $contract, ContractUsage $usage, ContractService $contracts): RedirectResponse
    {
        abort_unless($usage->contract_id === $contract->id, 404);
        $contracts->deleteUsage($usage);

        return back()->with('success', 'Intervention retirée.');
    }

    public function pdf(Contract $contract, ContractPdf $pdf): \Symfony\Component\HttpFoundation\Response
    {
        return response($pdf->render($contract), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.ContractPdf::filename($contract).'"']);
    }

    public function send(Contract $contract, ContractPdf $pdf, AuditLogger $audit): RedirectResponse
    {
        $contract->loadMissing(['customer', 'store']);
        $path = "contracts/{$contract->organization_id}/{$contract->id}/".ContractPdf::filename($contract);
        Storage::disk('local')->put($path, $pdf->render($contract));
        $portal = app(FeatureManager::class)->enabled('portal');
        $sent = CustomerMailer::send($contract->customer, $contract->store, [
            'subject' => "Votre contrat {$contract->number}",
            'lines' => ["Veuillez trouver en pièce jointe votre contrat « {$contract->title} », valable du ".$contract->starts_on->format('d/m/Y').' au '.$contract->ends_on->format('d/m/Y').'.'],
            'action_label' => $portal ? 'Voir mon contrat en ligne' : null,
            'action_url' => $portal ? route('portal.contract', $contract->public_token) : null,
            'attachment_path' => $path, 'attachment_name' => ContractPdf::filename($contract),
        ]);
        abort_unless($sent, 422, 'Le client n\'a pas d\'adresse e-mail ou refuse les e-mails.');
        $audit->log('contracts.sent', $contract);

        return back()->with('success', 'Contrat envoyé par e-mail.');
    }

    /** Rattache (ou détache) un ticket à un contrat actif du même client. */
    public function attachTicket(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate(['contract_id' => ['nullable', 'integer']]);
        $contract = $data['contract_id'] ? Contract::where('status', 'active')->where('customer_id', $ticket->customer_id)->findOrFail($data['contract_id']) : null;
        $ticket->forceFill(['contract_id' => $contract?->id])->save();

        return back()->with('success', $contract ? "Ticket rattaché au contrat {$contract->number}." : 'Ticket détaché du contrat.');
    }

    public function export(AuditLogger $audit): StreamedResponse
    {
        $audit->log('contracts.exported');

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Numéro', 'Client', 'Type', 'Objet', 'Statut', 'Début', 'Fin', 'Prix TVAC', 'Reconduction', 'Minutes incluses', 'Minutes utilisées'], ';');
            Contract::with('customer')->orderBy('id')->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $c) {
                    fputcsv($out, [$c->number, $c->customer?->display_name, Contract::TYPES[$c->type] ?? $c->type, $c->title, Contract::STATUSES[$c->status] ?? $c->status,
                        $c->starts_on->toDateString(), $c->ends_on->toDateString(), number_format((float) $c->price, 2, ',', ''), $c->auto_renew ? 'oui' : 'non',
                        $c->included_minutes, $c->used_minutes], ';');
                }
            });
            fclose($out);
        }, 'contrats-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'customer_id' => [$creating ? 'required' : 'prohibited', 'integer', Rule::exists('customers', 'id')->where('organization_id', app(TenantContext::class)->organizationId())->whereNull('deleted_at')],
            'type' => ['required', Rule::in(array_keys(Contract::TYPES))],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'internal_notes' => ['nullable', 'string', 'max:5000'],
            'starts_on' => [$creating ? 'required' : 'prohibited', 'date'],
            'duration_months' => ['required', 'integer', 'min:1', 'max:120'],
            'ends_on' => [$creating ? 'nullable' : 'required', 'date'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'vat_code' => ['required', 'string', 'max:20'],
            'auto_renew' => ['boolean'],
            'notice_days' => ['required', 'integer', 'min:0', 'max:365'],
            'included_hours' => ['nullable', 'numeric', 'min:0', 'max:10000'],
        ]);
        $data['included_minutes'] = isset($data['included_hours']) && $data['included_hours'] !== '' ? (int) round((float) $data['included_hours'] * 60) : null;
        unset($data['included_hours']);

        return $data;
    }
}
