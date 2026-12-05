<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Models\RepairPrice;
use App\Modules\Sales\Services\DocumentPresenter;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Sales\Services\PdfRenderer;
use App\Modules\Sales\Services\QuoteService;
use App\Modules\Sales\Support\SalesDocuments;
use App\Modules\Workshop\Http\Controllers\TicketController;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QuoteController extends SalesController
{
    public function __construct(private readonly QuoteService $quotes) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $request->only('search', 'status', 'store');

        $quotes = Quote::query()
            ->with(['customer:id,type,first_name,last_name,company_name', 'ticket:id,number', 'store:id,code'])
            ->search($filters['search'] ?? null)
            ->when(($filters['store'] ?? '') === 'all',
                fn ($q) => $q->whereIn('store_id', $user->accessibleStores()->pluck('id')),
                fn ($q) => $q->forCurrentStore())
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->latest('id')->paginate(30)->withQueryString();

        $quotes->getCollection()->transform(fn (Quote $q) => [
            'id' => $q->id, 'number' => $q->number, 'status' => $q->status, 'title' => $q->title,
            'issue_date' => $q->issue_date->toDateString(), 'valid_until' => $q->valid_until?->toDateString(),
            'total_gross' => (string) $q->total_gross, 'customer' => $q->customer?->display_name, 'customer_id' => $q->customer_id,
            'ticket' => $q->ticket?->number, 'ticket_id' => $q->ticket_id, 'store' => $q->store?->code,
        ]);

        return Inertia::render('Sales/Quotes/Index', [
            'quotes' => $quotes,
            'filters' => $filters,
            'statuses' => Quote::STATUSES,
        ]);
    }

    public function create(Request $request): Response
    {
        $store = self::currentStore();

        return Inertia::render('Sales/Documents/Form', ['kind' => 'quote', 'document' => null] + $this->formOptions($request, $store));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateDocument($request, ['valid_until' => ['nullable', 'date']]);
        $store = self::currentStore();
        $quote = $this->quotes->create($data, $data['lines'] ?? [], $store, $request->user());

        if ($request->boolean('send')) {
            return $this->send($request, $quote);
        }

        return redirect()->route('quotes.show', $quote)->with('success', "Devis {$quote->number} créé.");
    }

    public function show(Request $request, Quote $quote): Response
    {
        self::authorizeStore($request->user(), $quote);
        $quote->load(['customer', 'ticket.device', 'creator:id,name', 'invoices']);

        return Inertia::render('Sales/Quotes/Show', [
            'quote' => [
                'id' => $quote->id, 'number' => $quote->number, 'status' => $quote->status, 'title' => $quote->title,
                'customer' => self::customerOption($quote->customer), 'ticket' => self::ticketLink($quote->ticket),
                'internal_notes' => $quote->internal_notes, 'sent_at' => $quote->sent_at?->toIso8601String(),
                'reminded_at' => $quote->reminded_at?->toIso8601String(), 'refusal_reason' => $quote->refusal_reason,
                'has_signature' => (bool) $quote->signature_path, 'creator' => $quote->creator?->name,
                'created_at' => $quote->created_at->toIso8601String(), 'editable' => $quote->isEditable(),
                'portal_url' => route('portal.quote', $quote->public_token),
                'margin' => $request->user()->can('products.view_cost') ? self::margin($quote) : null,
            ],
            'document' => DocumentPresenter::present($quote),
            'invoices' => $quote->invoices->map(fn ($i) => SalesDocuments::invoiceSummary($i)),
            'statuses' => Quote::STATUSES,
        ]);
    }

    public function edit(Request $request, Quote $quote): Response
    {
        self::authorizeStore($request->user(), $quote);
        abort_unless($quote->isEditable(), 403, 'Ce devis ne peut plus être modifié.');
        $quote->load(['lines', 'customer', 'ticket.device', 'store']);

        return Inertia::render('Sales/Documents/Form', [
            'kind' => 'quote',
            'document' => [
                'id' => $quote->id, 'number' => $quote->number, 'customer' => self::customerOption($quote->customer),
                'ticket' => self::ticketLink($quote->ticket), 'price_mode' => $quote->price_mode, 'vat_regime' => $quote->vat_regime,
                'title' => $quote->title, 'notes' => $quote->notes, 'internal_notes' => $quote->internal_notes,
                'valid_until' => $quote->valid_until?->toDateString(), 'status' => $quote->status,
                'lines' => self::formLines($quote, $request->user()->can('products.view_cost')),
            ],
        ] + $this->formOptions($request, $quote->store));
    }

    public function update(Request $request, Quote $quote): RedirectResponse
    {
        self::authorizeStore($request->user(), $quote);
        $data = $this->validateDocument($request, ['valid_until' => ['nullable', 'date']]);
        $lines = $data['lines'] ?? [];
        unset($data['lines']);
        $this->quotes->update($quote, $data, $lines);

        if ($request->boolean('send')) {
            return $this->send($request, $quote->refresh());
        }

        return redirect()->route('quotes.show', $quote)->with('success', 'Devis enregistré.');
    }

    public function destroy(Request $request, Quote $quote): RedirectResponse
    {
        self::authorizeStore($request->user(), $quote);
        abort_unless(in_array($quote->status, ['draft', 'refused', 'expired'], true), 403, 'Seul un devis brouillon, refusé ou expiré peut être supprimé.');
        $quote->delete();

        return redirect()->route('quotes.index')->with('success', "Devis {$quote->number} supprimé.");
    }

    public function send(Request $request, Quote $quote): RedirectResponse
    {
        self::authorizeStore($request->user(), $quote);
        $sent = $this->quotes->send($quote, $request->user());

        return redirect()->route('quotes.show', $quote)->with($sent ? 'success' : 'error', $sent
            ? "Devis {$quote->number} envoyé par e-mail au client."
            : "Devis marqué comme envoyé, mais aucun e-mail n'est parti (adresse absente ou refusée) : transmettez-le en main propre ou par téléphone.");
    }

    public function accept(Request $request, Quote $quote): RedirectResponse
    {
        self::authorizeStore($request->user(), $quote);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'signature' => ['nullable', 'string', 'max:1500000']]);
        $this->quotes->accept($quote, $data['name'], $data['signature'] ?? null, $request->ip(), $request->user());

        return back()->with('success', 'Devis accepté.');
    }

    public function refuse(Request $request, Quote $quote): RedirectResponse
    {
        self::authorizeStore($request->user(), $quote);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $this->quotes->refuse($quote, $data['reason'] ?? null, $request->user());

        return back()->with('success', 'Devis marqué comme refusé.');
    }

    public function duplicate(Request $request, Quote $quote): RedirectResponse
    {
        self::authorizeStore($request->user(), $quote);
        $copy = $this->quotes->duplicate($quote, $request->user());

        return redirect()->route('quotes.edit', $copy)->with('success', "Copie créée : devis {$copy->number}.");
    }

    public function invoice(Request $request, Quote $quote, InvoiceService $invoices): RedirectResponse
    {
        self::authorizeStore($request->user(), $quote);
        abort_unless($request->user()->can('invoices.create'), 403);
        $data = $request->validate(['percent' => ['nullable', 'numeric', 'min:1', 'max:99']]);
        $invoice = $invoices->fromQuote($quote, $request->user(), isset($data['percent']) ? (float) $data['percent'] : null);

        return redirect()->route('invoices.edit', $invoice)->with('success', $invoice->is_deposit
            ? "Facture d'acompte préparée : vérifiez-la puis émettez-la."
            : 'Facture préparée à partir du devis : vérifiez-la puis émettez-la.');
    }

    public function pdf(Request $request, Quote $quote, PdfRenderer $pdf): \Symfony\Component\HttpFoundation\Response
    {
        self::authorizeStore($request->user(), $quote);

        return response($pdf->render($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.PdfRenderer::filename($quote).'"',
        ]);
    }

    public function signature(Request $request, Quote $quote): StreamedResponse
    {
        self::authorizeStore($request->user(), $quote);
        abort_unless($quote->signature_path && Storage::disk('local')->exists($quote->signature_path), 404);

        return Storage::disk('local')->response($quote->signature_path, null, ['Cache-Control' => 'private, max-age=0']);
    }

    /** Tarifs de la grille qui correspondent à l'appareil du ticket. */
    public function repairPrices(Request $request, Ticket $ticket): JsonResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $ticket->load(['device', 'store']);

        return response()->json(RepairPrice::forDevice($ticket->device)->get()->map(fn (RepairPrice $p) => [
            'id' => $p->id, 'label' => $p->label, 'model' => $p->model, 'price' => (string) $p->price, 'duration_minutes' => $p->duration_minutes,
        ]));
    }

    public function fromTicket(Request $request, Ticket $ticket): RedirectResponse
    {
        TicketController::authorizeStore($request->user(), $ticket);
        $data = $request->validate(['repair_price_ids' => ['required', 'array', 'min:1'], 'repair_price_ids.*' => ['integer']]);
        $quote = $this->quotes->fromRepairPrices($ticket, $data['repair_price_ids'], $request->user());

        return redirect()->route('quotes.show', $quote)->with('success', "Devis {$quote->number} créé depuis la grille de tarifs.");
    }

    private static function margin(Quote $quote): ?array
    {
        $quote->loadMissing('lines');
        $known = $quote->lines->filter(fn ($l) => $l->getRawOriginal('unit_cost') !== null);
        if ($known->isEmpty()) {
            return null;
        }
        $cost = $known->sum(fn ($l) => (float) $l->getRawOriginal('unit_cost') * (float) $l->quantity);
        $net = (float) $quote->total_net;

        return ['cost' => round($cost, 2), 'margin' => round($net - $cost, 2), 'complete' => $known->count() === $quote->lines->count()];
    }
}
