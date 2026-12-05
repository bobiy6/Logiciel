<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Sequences\SequenceGenerator;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Sales\Events\InvoiceIssued;
use App\Modules\Sales\Events\PaymentDeleted;
use App\Modules\Sales\Events\PaymentRecorded;
use App\Modules\Sales\Models\Invoice;
use App\Modules\Sales\Models\Payment;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Support\DocumentCalculator;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Sales\Support\VatRates;
use App\Modules\Sales\Support\VatRegime;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Factures et notes de crédit.
 *
 * Brouillon : modifiable, sans numéro. Émission : numéro sans trou (verrou sur la séquence),
 * copie des données du vendeur et du client, mentions légales, chaînage par hash. Ensuite le
 * document est figé (triggers PostgreSQL) : toute correction passe par une note de crédit.
 */
class InvoiceService
{
    public const PATTERNS = [
        'invoice' => '{store}-F{year}-{n:5}',
        'credit_note' => '{store}-NC{year}-{n:5}',
    ];

    public function __construct(
        private readonly SequenceGenerator $sequences,
        private readonly DocumentLines $lines,
        private readonly AuditLogger $audit,
        private readonly PdfRenderer $pdf,
    ) {}

    public function createDraft(array $data, array $lines, Store $store, User $user, string $type = 'invoice'): Invoice
    {
        return DB::transaction(function () use ($data, $lines, $store, $user, $type) {
            $customer = Customer::findOrFail($data['customer_id']);
            $invoice = new Invoice([
                'type' => $type,
                'customer_id' => $customer->id,
                'ticket_id' => $data['ticket_id'] ?? null,
                'quote_id' => $data['quote_id'] ?? null,
                'credited_invoice_id' => $data['credited_invoice_id'] ?? null,
                'is_deposit' => $data['is_deposit'] ?? false,
                'price_mode' => $data['price_mode'] ?? ($customer->type === 'company' ? 'net' : 'gross'),
                'vat_regime' => $data['vat_regime'] ?? VatRegime::detect($store, $customer),
                'supply_date' => $data['supply_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'title' => $data['title'] ?? null,
                'notes' => $data['notes'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
            ]);
            $invoice->forceFill(['store_id' => $store->id, 'created_by' => $user->id])->save();
            $invoice->setRelation('store', $store);
            $this->lines->sync($invoice, $lines);

            return $invoice->refresh();
        });
    }

    public function updateDraft(Invoice $invoice, array $data, array $lines): Invoice
    {
        $this->ensureDraft($invoice);

        return DB::transaction(function () use ($invoice, $data, $lines) {
            $invoice->fill($data)->save();
            $this->lines->sync($invoice, $lines);

            return $invoice->refresh();
        });
    }

    public function deleteDraft(Invoice $invoice): void
    {
        $this->ensureDraft($invoice);
        $invoice->delete();
    }

    /** Facture (ou facture d'acompte) à partir d'un devis. */
    public function fromQuote(Quote $quote, User $user, ?float $depositPercent = null): Invoice
    {
        if (! in_array($quote->status, ['accepted', 'sent', 'draft'], true)) {
            throw ValidationException::withMessages(['quote' => 'Ce devis ne peut plus être facturé.']);
        }
        $quote->loadMissing(['lines', 'store']);

        if ($depositPercent !== null) {
            if ($depositPercent <= 0 || $depositPercent >= 100) {
                throw ValidationException::withMessages(['percent' => "Le pourcentage d'acompte doit être compris entre 1 et 99."]);
            }
            $lines = [];
            foreach ($quote->lines->groupBy(fn ($l) => (string) $l->vat_rate) as $rate => $group) {
                $base = $group->reduce(fn ($sum, $l) => $sum->plus((string) $l->total), BigDecimal::zero());
                $amount = $base->multipliedBy((string) $depositPercent)->dividedBy(100, 2, RoundingMode::HalfUp);
                $lines[] = [
                    'description' => "Acompte de {$depositPercent} % sur le devis {$quote->number}".($quote->lines->pluck('vat_rate')->unique()->count() > 1 ? " (TVA {$rate} %)" : ''),
                    'product_type' => 'service', 'quantity' => 1, 'unit_price' => (string) $amount, 'vat_code' => $group->first()->vat_code,
                ];
            }

            return $this->createDraft([
                'customer_id' => $quote->customer_id, 'ticket_id' => $quote->ticket_id, 'quote_id' => $quote->id, 'is_deposit' => true,
                'price_mode' => $quote->price_mode, 'vat_regime' => $quote->vat_regime, 'title' => "Acompte — {$quote->title}",
            ], $lines, $quote->store, $user);
        }

        // Facture finale : lignes du devis, moins les factures d'acompte déjà émises.
        $lines = DocumentLines::export($quote);
        $deposits = Invoice::where('quote_id', $quote->id)->where('is_deposit', true)->issued()->with('lines')->get();
        foreach ($deposits as $deposit) {
            array_push($lines, ...DocumentLines::export($deposit, '-', "Déduction de la facture d'acompte {$deposit->number} — "));
        }

        return $this->createDraft([
            'customer_id' => $quote->customer_id, 'ticket_id' => $quote->ticket_id, 'quote_id' => $quote->id,
            'price_mode' => $quote->price_mode, 'vat_regime' => $quote->vat_regime, 'title' => $quote->title, 'notes' => $quote->notes,
        ], $lines, $quote->store, $user);
    }

    /** Facture depuis un ticket : reprend le devis accepté, sinon le prix estimé. */
    public function fromTicket(Ticket $ticket, User $user): Invoice
    {
        $ticket->loadMissing(['customer', 'device', 'store']);
        $quote = Quote::where('ticket_id', $ticket->id)->where('status', 'accepted')->latest('id')->first();
        if ($quote) {
            return $this->fromQuote($quote, $user);
        }

        $mode = $ticket->customer->type === 'company' ? 'net' : 'gross';
        $lines = [];
        $extraGross = 0.0;
        // Pièces prévues pour le ticket (module Stock) : facturées au prix du catalogue.
        foreach (app()->tagged('sales.ticket_lines') as $provider) {
            foreach ($provider->linesFor($ticket) as $line) {
                $extraGross += (float) $line['quantity'] * (float) $line['unit_price_gross'];
                $lines[] = [
                    'product_id' => $line['product_id'] ?? null,
                    'product_type' => $line['product_type'],
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit_price' => DocumentCalculator::convertUnitPrice($line['unit_price_gross'], VatRates::rate($ticket->store, $line['vat_code']), 'gross', $mode),
                    'vat_code' => $line['vat_code'],
                ];
            }
        }
        // Main-d'œuvre = prix estimé moins les pièces déjà listées.
        $labour = round((float) $ticket->estimated_price - $extraGross, 2);
        if ($labour > 0) {
            array_unshift($lines, [
                'product_type' => 'service',
                'description' => ($extraGross > 0 ? "Main-d'œuvre — réparation " : 'Réparation ')."{$ticket->device->label} (ticket {$ticket->number})",
                'quantity' => 1,
                'unit_price' => DocumentCalculator::convertUnitPrice((string) $labour, VatRates::rate($ticket->store, 'standard'), 'gross', $mode),
                'vat_code' => 'standard',
            ]);
        }

        return $this->createDraft([
            'customer_id' => $ticket->customer_id, 'ticket_id' => $ticket->id, 'price_mode' => $mode,
            'title' => "Réparation {$ticket->device->label}",
            'supply_date' => ($ticket->picked_up_at ?? now())->toDateString(),
        ], $lines, $ticket->store, $user);
    }

    /** Brouillon de note de crédit reprenant toutes les lignes de la facture (modifiable avant émission). */
    public function draftCreditNote(Invoice $invoice, User $user): Invoice
    {
        if ($invoice->isDraft() || $invoice->isCreditNote()) {
            throw ValidationException::withMessages(['invoice' => 'Seule une facture émise peut être créditée.']);
        }
        $remaining = (float) $invoice->total_gross - (float) $invoice->amount_credited;
        if ($remaining <= 0) {
            throw ValidationException::withMessages(['invoice' => 'Cette facture est déjà entièrement créditée.']);
        }
        $invoice->loadMissing(['lines', 'store']);

        return $this->createDraft([
            'customer_id' => $invoice->customer_id, 'ticket_id' => $invoice->ticket_id, 'credited_invoice_id' => $invoice->id,
            'price_mode' => $invoice->price_mode, 'vat_regime' => $invoice->vat_regime,
            'title' => "Note de crédit sur la facture {$invoice->number}",
        ], DocumentLines::export($invoice), $invoice->store, $user, 'credit_note');
    }

    /** Annulation complète d'une facture : note de crédit totale émise immédiatement. */
    public function cancel(Invoice $invoice, User $user, ?string $reason = null): Invoice
    {
        if ((float) $invoice->amount_credited > 0) {
            throw ValidationException::withMessages(['invoice' => 'Cette facture a déjà une note de crédit : créditez le solde manuellement.']);
        }

        return DB::transaction(function () use ($invoice, $user, $reason) {
            $credit = $this->draftCreditNote($invoice, $user);
            if ($reason) {
                $credit->forceFill(['notes' => "Motif : {$reason}"])->save();
            }

            return $this->issue($credit, $user);
        });
    }

    public function issue(Invoice $invoice, User $user): Invoice
    {
        return DB::transaction(function () use ($invoice, $user) {
            $invoice = Invoice::with(['lines', 'customer', 'store'])->lockForUpdate()->findOrFail($invoice->id);
            $this->ensureDraft($invoice);
            $store = $invoice->store;

            if ($invoice->lines->isEmpty()) {
                throw ValidationException::withMessages(['invoice' => 'Ajoutez au moins une ligne avant d\'émettre le document.']);
            }
            // Recalcul de sécurité à partir des lignes enregistrées.
            $this->lines->sync($invoice, DocumentLines::export($invoice->load('lines')));
            $invoice->refresh()->load(['lines', 'customer', 'store']);

            if ((float) $invoice->total_gross <= 0) {
                throw ValidationException::withMessages(['invoice' => 'Le total du document doit être positif.']);
            }

            $credited = null;
            if ($invoice->isCreditNote()) {
                $credited = Invoice::lockForUpdate()->findOrFail($invoice->credited_invoice_id);
                if ($credited->isDraft() || $credited->customer_id !== $invoice->customer_id) {
                    throw ValidationException::withMessages(['invoice' => 'Facture d\'origine invalide.']);
                }
                if ((float) $invoice->total_gross > (float) $credited->total_gross - (float) $credited->amount_credited + 0.001) {
                    throw ValidationException::withMessages(['invoice' => 'Le montant dépasse le solde encore créditable de la facture '.$credited->number.'.']);
                }
            }

            $seq = $this->sequences->next($invoice->type, $store, null, self::PATTERNS[$invoice->type]);
            $today = now($store->timezone)->startOfDay();
            $business = $invoice->customer->type === 'company';
            $terms = (int) SalesSettings::get($business ? 'payment_terms_days_business' : 'payment_terms_days');

            $previousHash = Invoice::where('store_id', $store->id)->where('type', $invoice->type)->issued()
                ->orderByDesc('issued_at')->orderByDesc('id')->value('hash');

            $country = $store->country();
            $invoice->forceFill([
                'status' => 'issued',
                'number' => $seq['formatted'],
                'year' => $seq['year'],
                'sequence' => $seq['number'],
                'issue_date' => $today->toDateString(),
                'supply_date' => ($invoice->supply_date ?? $today)->toDateString(),
                'due_date' => $invoice->isCreditNote() ? null : (($invoice->due_date && $invoice->due_date->gte($today)) ? $invoice->due_date : $today->copy()->addDays($terms))->toDateString(),
                'seller' => DocumentPresenter::seller($store),
                'buyer' => DocumentPresenter::buyer($invoice->customer),
                'mentions' => DocumentPresenter::mentions($store, $invoice->vat_regime, $business, $invoice->lines->contains(fn ($l) => $l->vat_scheme === 'margin')),
                'payment_reference' => $invoice->isCreditNote() ? null : $country->paymentReference($seq['formatted'], $seq['year'], $seq['number'], $store->id),
                'rules_version' => $country->rulesVersion(),
                'issued_at' => now(),
                'issued_by' => $user->id,
                'previous_hash' => $previousHash,
            ]);
            $invoice->hash = self::computeHash($invoice);
            $invoice->save();

            if ($credited) {
                $open = max(0, (float) $credited->total_gross - (float) $credited->amount_paid - (float) $credited->amount_credited);
                $credited->amount_credited = (string) BigDecimal::of((string) $credited->amount_credited)->plus((string) $invoice->total_gross);
                $this->refreshPaymentStatus($credited);
                // La partie imputée sur le solde ouvert est réglée d'office ; le reste est à rembourser.
                $invoice->amount_paid = number_format(min((float) $invoice->total_gross, $open), 2, '.', '');
                $this->refreshPaymentStatus($invoice);
            }

            if ($invoice->quote_id && ! $invoice->is_deposit && $invoice->type === 'invoice') {
                Quote::whereKey($invoice->quote_id)->update(['status' => 'invoiced']);
            }

            InvoiceIssued::dispatch($invoice);

            $this->audit->log($invoice->isCreditNote() ? 'credit_notes.issued' : 'invoices.issued', $invoice, null, [
                'number' => $invoice->number, 'total_gross' => (string) $invoice->total_gross, 'hash' => $invoice->hash,
            ]);

            return $invoice;
        });
    }

    /** Empreinte du contenu figé, chaînée à la précédente (intégrité vérifiable : sales:verify). */
    public static function computeHash(Invoice $invoice): string
    {
        $payload = [
            'previous' => $invoice->previous_hash,
            'type' => $invoice->type,
            'number' => $invoice->number,
            'issue_date' => $invoice->issue_date instanceof \DateTimeInterface ? $invoice->issue_date->format('Y-m-d') : (string) $invoice->issue_date,
            'customer_id' => $invoice->customer_id,
            'buyer' => $invoice->buyer,
            'seller_vat' => $invoice->seller['vat_number'] ?? null,
            'total_net' => number_format((float) $invoice->total_net, 2, '.', ''),
            'total_vat' => number_format((float) $invoice->total_vat, 2, '.', ''),
            'total_gross' => number_format((float) $invoice->total_gross, 2, '.', ''),
            'lines' => $invoice->lines->map(fn ($l) => array_merge(
                [$l->description, (string) $l->quantity, (string) $l->unit_price, (string) $l->vat_rate, (string) $l->total],
                $l->vat_scheme ? [$l->vat_scheme] : [],
            ))->all(),
        ];

        return hash('sha256', json_encode(self::canonical($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Tri récursif des clés : PostgreSQL (jsonb) ne conserve pas l'ordre des clés. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::canonical(...), $value);
    }

    public function send(Invoice $invoice, User $user): bool
    {
        if ($invoice->isDraft()) {
            throw ValidationException::withMessages(['invoice' => 'Émettez le document avant de l\'envoyer.']);
        }
        $invoice->loadMissing(['customer', 'store']);
        $path = $this->pdf->stored($invoice);
        $portal = app(FeatureManager::class)->enabled('portal');
        $label = $invoice->isCreditNote() ? 'note de crédit' : 'facture';

        $sent = CustomerMailer::send($invoice->customer, $invoice->store, [
            'subject' => ucfirst($label)." {$invoice->number} — {$invoice->store->name}",
            'lines' => array_values(array_filter([
                "Veuillez trouver ci-joint votre {$label} {$invoice->number} d'un montant de ".number_format((float) $invoice->total_gross, 2, ',', ' ').' €.',
                ! $invoice->isCreditNote() && (float) $invoice->balance() > 0
                    ? 'Montant restant à payer : '.number_format((float) $invoice->balance(), 2, ',', ' ').' €'.($invoice->due_date ? ' avant le '.$invoice->due_date->format('d/m/Y') : '').'.'
                    : null,
                ! $invoice->isCreditNote() && $invoice->payment_reference && (float) $invoice->balance() > 0 ? "Communication pour le virement : {$invoice->payment_reference}" : null,
            ])),
            'action_label' => $portal ? 'Télécharger le document' : null,
            'action_url' => $portal ? route('portal.invoice', $invoice->public_token) : null,
            'attachment_path' => $path,
            'attachment_name' => PdfRenderer::filename($invoice),
        ]);

        if ($sent) {
            $invoice->forceFill(['sent_at' => now()])->save();
        }
        $this->audit->log('invoices.sent', $invoice, null, ['emailed' => $sent]);

        return $sent;
    }

    /**
     * Enregistre un paiement (ou un remboursement, sur une note de crédit).
     *
     * @param  array{amount: mixed, method: string, paid_on?: string, reference?: ?string, notes?: ?string}  $data
     */
    public function addPayment(Invoice $invoice, array $data, User $user): Payment
    {
        return DB::transaction(function () use ($invoice, $data, $user) {
            $invoice = Invoice::with('store')->lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->isDraft()) {
                throw ValidationException::withMessages(['amount' => 'Émettez le document avant d\'enregistrer un paiement.']);
            }
            $amount = (float) $data['amount'];
            if ($amount <= 0 || $amount > (float) $invoice->balance() + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Le montant doit être compris entre 0,01 € et le solde ('.number_format((float) $invoice->balance(), 2, ',', ' ').' €).']);
            }

            $methods = self::paymentMethods($invoice->store, true);
            if (! isset($methods[$data['method']])) {
                throw ValidationException::withMessages(['method' => 'Moyen de paiement non disponible.']);
            }

            $limit = $invoice->store->country()->cashPaymentLimit();
            if ($data['method'] === 'cash' && $limit !== null && ! $invoice->isCreditNote()) {
                $cash = (float) $invoice->payments()->where('method', 'cash')->sum('amount') + $amount;
                if ($cash > (float) $limit) {
                    throw ValidationException::withMessages(['amount' => 'Paiement en espèces limité par la loi à '.number_format((float) $limit, 0, ',', ' ').' € par opération.']);
                }
            }

            $payment = $invoice->payments()->create([
                'store_id' => $invoice->store_id,
                'customer_id' => $invoice->customer_id,
                'amount' => number_format($amount, 2, '.', ''),
                'method' => $data['method'],
                'paid_on' => $data['paid_on'] ?? now()->toDateString(),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);

            $invoice->amount_paid = (string) BigDecimal::of((string) $invoice->amount_paid)->plus($payment->amount);
            $this->refreshPaymentStatus($invoice);
            PaymentRecorded::dispatch($payment, $invoice);

            return $payment;
        });
    }

    public function deletePayment(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $invoice = Invoice::lockForUpdate()->findOrFail($payment->invoice_id);
            $payment->delete();
            PaymentDeleted::dispatch($payment, $invoice);
            $invoice->amount_paid = (string) BigDecimal::of((string) $invoice->amount_paid)->minus((string) $payment->amount);
            $this->refreshPaymentStatus($invoice);
        });
    }

    public function refreshPaymentStatus(Invoice $invoice): void
    {
        $settled = (float) $invoice->amount_paid + (float) $invoice->amount_credited;
        $total = (float) $invoice->total_gross;
        $status = $settled + 0.001 >= $total ? 'paid' : ($settled > 0 ? 'partial' : 'unpaid');

        $invoice->forceFill([
            'payment_status' => $status,
            'paid_at' => $status === 'paid' ? ($invoice->paid_at ?? now()) : null,
        ])->save();
    }

    /** @return array<string, string> moyens de paiement du pays, filtrés par les options activées */
    public static function paymentMethods(Store $store, bool $withPoints = false): array
    {
        $features = app(FeatureManager::class);

        return collect($store->country()->paymentMethods())
            ->filter(fn ($label, $key) => ! in_array($key, ['cash', 'card', 'transfer'], true) || $features->enabled("payment_{$key}"))
            ->when($withPoints && $features->enabled('points'), fn ($c) => $c->put('points', 'Points'))
            ->all();
    }

    private function ensureDraft(Invoice $invoice): void
    {
        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages(['invoice' => 'Ce document est émis : il ne peut plus être modifié. Utilisez une note de crédit.']);
        }
    }
}
