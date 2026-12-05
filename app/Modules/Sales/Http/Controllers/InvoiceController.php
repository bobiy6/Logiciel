<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Loyalty\Support\InvoicePoints;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Services\DocumentPresenter;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Sales\Services\PdfRenderer;
use App\Modules\Sales\Support\SalesDocuments;
use App\Modules\Workshop\Http\Controllers\TicketController;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends SalesController
{
    public function __construct(private readonly InvoiceService $invoices) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $request->only('search', 'view', 'store');
        $view = $filters['view'] ?? 'all';

        $query = Invoice::query()
            ->with(['customer:id,type,first_name,last_name,company_name', 'store:id,code'])
            ->search($filters['search'] ?? null)
            ->when(($filters['store'] ?? '') === 'all',
                fn ($q) => $q->whereIn('store_id', $user->accessibleStores()->pluck('id')),
                fn ($q) => $q->forCurrentStore())
            ->when(! $user->can('credit_notes.view'), fn ($q) => $q->where('type', 'invoice'))
            ->when($view === 'drafts', fn ($q) => $q->where('status', 'draft'))
            ->when($view === 'unpaid', fn ($q) => $q->unpaid())
            ->when($view === 'overdue', fn ($q) => $q->unpaid()->whereDate('due_date', '<', now()->toDateString()))
            ->when($view === 'credit_notes', fn ($q) => $q->where('type', 'credit_note'))
            ->when($view === 'all', fn ($q) => $q->where(fn ($w) => $w->where('status', 'issued')->orWhere('status', 'draft')));

        $invoices = $query->orderByRaw("status = 'draft' desc")->orderByDesc('issue_date')->orderByDesc('id')->paginate(30)->withQueryString();
        $invoices->getCollection()->transform(fn (Invoice $i) => SalesDocuments::invoiceSummary($i) + [
            'customer' => $i->customer?->display_name, 'customer_id' => $i->customer_id, 'store' => $i->store?->code,
        ]);

        $unpaid = Invoice::unpaid()->forCurrentStore();

        return Inertia::render('Sales/Invoices/Index', [
            'invoices' => $invoices,
            'filters' => $filters + ['view' => $view],
            'stats' => [
                'unpaid' => round((float) (clone $unpaid)->sum(DB::raw('total_gross - amount_paid - amount_credited')), 2),
                'overdue' => (clone $unpaid)->whereDate('due_date', '<', now()->toDateString())->count(),
                'drafts' => Invoice::forCurrentStore()->where('status', 'draft')->count(),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Sales/Documents/Form', ['kind' => 'invoice', 'document' => null] + $this->formOptions($request, self::currentStore()));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateDocument($request, $this->dateRules());
        $invoice = $this->invoices->createDraft($data, $data['lines'] ?? [], self::currentStore(), $request->user());

        if ($request->boolean('issue')) {
            return $this->issue($request, $invoice);
        }

        return redirect()->route('invoices.show', $invoice)->with('success', 'Brouillon de facture enregistré.');
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        $user = $request->user();
        $this->authorizeView($request, $invoice);
        $invoice->load(['customer', 'ticket.device', 'creator:id,name', 'issuer:id,name', 'payments.creator:id,name', 'creditNotes', 'creditedInvoice', 'quote', 'store']);

        return Inertia::render('Sales/Invoices/Show', [
            'invoice' => [
                'id' => $invoice->id, 'type' => $invoice->type, 'number' => $invoice->number, 'status' => $invoice->status,
                'title' => $invoice->title, 'is_deposit' => $invoice->is_deposit, 'label' => $invoice->label(),
                'customer' => self::customerOption($invoice->customer), 'ticket' => self::ticketLink($invoice->ticket),
                'quote' => $invoice->quote ? ['id' => $invoice->quote->id, 'number' => $invoice->quote->number] : null,
                'credited' => $invoice->creditedInvoice ? ['id' => $invoice->creditedInvoice->id, 'number' => $invoice->creditedInvoice->number] : null,
                'internal_notes' => $invoice->internal_notes, 'creator' => $invoice->creator?->name, 'issuer' => $invoice->issuer?->name,
                'issued_at' => $invoice->issued_at?->toIso8601String(), 'sent_at' => $invoice->sent_at?->toIso8601String(),
                'created_at' => $invoice->created_at->toIso8601String(), 'hash' => $invoice->hash ? substr($invoice->hash, 0, 16) : null,
                'total_gross' => (string) $invoice->total_gross, 'amount_paid' => (string) $invoice->amount_paid,
                'amount_credited' => (string) $invoice->amount_credited, 'balance' => $invoice->balance(),
                'payment_status' => $invoice->payment_status, 'is_overdue' => $invoice->isOverdue(),
                'reminder_count' => $invoice->reminder_count, 'portal_url' => $invoice->isDraft() ? null : route('portal.invoice', $invoice->public_token),
                'credit_notes' => $invoice->creditNotes->map(fn ($c) => SalesDocuments::invoiceSummary($c)),
                'payments' => $user->can('payments.view') ? $invoice->payments->map(fn (Payment $p) => [
                    'id' => $p->id, 'amount' => (string) $p->amount, 'method' => $p->method, 'paid_on' => $p->paid_on->toDateString(),
                    'reference' => $p->reference, 'notes' => $p->notes, 'creator' => $p->creator?->name,
                ]) : null,
            ],
            'document' => DocumentPresenter::present($invoice),
            'paymentMethods' => InvoiceService::paymentMethods($invoice->store, (bool) $invoice->customer_id),
            'cashLimit' => $invoice->store->country()->cashPaymentLimit(),
            'points' => InvoicePoints::for($invoice),
        ]);
    }

    public function edit(Request $request, Invoice $invoice): Response
    {
        $this->authorizeDraft($request, $invoice);
        $invoice->load(['lines', 'customer', 'ticket.device', 'store', 'creditedInvoice']);

        return Inertia::render('Sales/Documents/Form', [
            'kind' => $invoice->type,
            'document' => [
                'id' => $invoice->id, 'customer' => self::customerOption($invoice->customer), 'ticket' => self::ticketLink($invoice->ticket),
                'price_mode' => $invoice->price_mode, 'vat_regime' => $invoice->vat_regime, 'title' => $invoice->title,
                'notes' => $invoice->notes, 'internal_notes' => $invoice->internal_notes, 'is_deposit' => $invoice->is_deposit,
                'supply_date' => $invoice->supply_date?->toDateString(), 'due_date' => $invoice->due_date?->toDateString(),
                'credited' => $invoice->creditedInvoice ? ['id' => $invoice->creditedInvoice->id, 'number' => $invoice->creditedInvoice->number, 'remaining' => number_format((float) $invoice->creditedInvoice->total_gross - (float) $invoice->creditedInvoice->amount_credited, 2, '.', '')] : null,
                'lines' => self::formLines($invoice, $request->user()->can('products.view_cost')),
            ],
        ] + $this->formOptions($request, $invoice->store));
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeDraft($request, $invoice);
        $data = $this->validateDocument($request, $this->dateRules());
        if ($invoice->isCreditNote()) {
            $data['customer_id'] = $invoice->customer_id; // une note de crédit reste liée au client de la facture
        }
        $lines = $data['lines'] ?? [];
        unset($data['lines']);
        $this->invoices->updateDraft($invoice, $data, $lines);

        if ($request->boolean('issue')) {
            return $this->issue($request, $invoice->refresh());
        }

        return redirect()->route('invoices.show', $invoice)->with('success', 'Brouillon enregistré.');
    }

    public function destroy(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeDraft($request, $invoice);
        $this->invoices->deleteDraft($invoice);

        return redirect()->route('invoices.index')->with('success', 'Brouillon supprimé.');
    }

    public function issue(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeView($request, $invoice);
        abort_unless($request->user()->can($invoice->isCreditNote() ? 'credit_notes.create' : 'invoices.issue'), 403);
        $invoice = $this->invoices->issue($invoice, $request->user());

        $message = ($invoice->isCreditNote() ? 'Note de crédit ' : 'Facture ').$invoice->number.' émise. Elle ne peut plus être modifiée.';
        if ($request->boolean('send') || $request->boolean('send_after_issue')) {
            $sent = $this->invoices->send($invoice, $request->user());
            $message .= $sent ? ' Envoyée par e-mail.' : ' Pas d\'e-mail envoyé (adresse absente ou refusée).';
        }

        return redirect()->route('invoices.show', $invoice)->with('success', $message);
    }

    public function send(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeView($request, $invoice);
        $sent = $this->invoices->send($invoice, $request->user());

        return back()->with($sent ? 'success' : 'error', $sent ? 'Document envoyé par e-mail au client.' : 'Aucun e-mail envoyé : le client n\'a pas d\'adresse e-mail ou refuse les e-mails.');
    }

    public function creditNote(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeView($request, $invoice);
        $credit = $this->invoices->draftCreditNote($invoice, $request->user());

        return redirect()->route('invoices.edit', $credit)->with('success', 'Note de crédit préparée : ajustez les lignes si le crédit est partiel, puis émettez-la.');
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeView($request, $invoice);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $credit = $this->invoices->cancel($invoice, $request->user(), $data['reason']);

        return redirect()->route('invoices.show', $credit)->with('success', "Facture {$invoice->number} annulée par la note de crédit {$credit->number}.");
    }

    public function fromTicket(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $invoice = $this->invoices->fromTicket($ticket, $request->user());

        return redirect()->route('invoices.edit', $invoice)->with('success', 'Facture préparée depuis le ticket : vérifiez les lignes puis émettez-la.');
    }

    public function pdf(Request $request, Invoice $invoice, PdfRenderer $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $this->authorizeView($request, $invoice);
        $disposition = ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.PdfRenderer::filename($invoice).'"';

        if ($invoice->isDraft()) {
            return response($pdf->render($invoice), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition]);
        }

        return response(Storage::disk('local')->get($pdf->stored($invoice)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition]);
    }

    public function storePayment(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeView($request, $invoice);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'method' => ['required', 'string', 'max:20'],
            'paid_on' => ['nullable', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $this->invoices->addPayment($invoice, $data, $request->user());

        return back()->with('success', $invoice->isCreditNote() ? 'Remboursement enregistré.' : 'Paiement enregistré.');
    }

    public function destroyPayment(Request $request, Payment $payment): RedirectResponse
    {
        abort_unless($request->user()->canAccessStore($payment->store_id), 403);
        $this->invoices->deletePayment($payment);

        return back()->with('success', 'Paiement supprimé.');
    }

    private function dateRules(): array
    {
        return ['supply_date' => ['nullable', 'date'], 'due_date' => ['nullable', 'date']];
    }

    private function authorizeView(Request $request, Invoice $invoice): void
    {
        self::authorizeStore($request->user(), $invoice);
        abort_unless($request->user()->can($invoice->isCreditNote() ? 'credit_notes.view' : 'invoices.view'), 403);
    }

    private function authorizeDraft(Request $request, Invoice $invoice): void
    {
        self::authorizeStore($request->user(), $invoice);
        abort_unless($request->user()->can($invoice->isCreditNote() ? 'credit_notes.create' : 'invoices.create'), 403);
        abort_unless($invoice->isDraft(), 403, 'Ce document est émis : il ne peut plus être modifié.');
    }
}
