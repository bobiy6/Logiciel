<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Sequences\SequenceGenerator;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Sales\Models\Quote;
use App\Modules\Sales\Models\RepairPrice;
use App\Modules\Sales\Support\DocumentCalculator;
use App\Modules\Sales\Support\SalesSettings;
use App\Modules\Sales\Support\VatRates;
use App\Modules\Sales\Support\VatRegime;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class QuoteService
{
    public const PATTERN = '{store}-D{year}-{n:5}';

    public function __construct(
        private readonly SequenceGenerator $sequences,
        private readonly DocumentLines $lines,
        private readonly AuditLogger $audit,
        private readonly PdfRenderer $pdf,
    ) {}

    public function create(array $data, array $lines, Store $store, User $user): Quote
    {
        return DB::transaction(function () use ($data, $lines, $store, $user) {
            $customer = Customer::findOrFail($data['customer_id']);
            $seq = $this->sequences->next('quote', $store, null, self::PATTERN);

            $quote = new Quote([
                'customer_id' => $customer->id,
                'ticket_id' => $data['ticket_id'] ?? null,
                'price_mode' => $data['price_mode'] ?? ($customer->type === 'company' ? 'net' : 'gross'),
                'vat_regime' => $data['vat_regime'] ?? VatRegime::detect($store, $customer),
                'issue_date' => $data['issue_date'] ?? now()->toDateString(),
                'valid_until' => $data['valid_until'] ?? now()->addDays((int) SalesSettings::get('quote_validity_days'))->toDateString(),
                'title' => $data['title'] ?? null,
                'notes' => $data['notes'] ?? null,
                'internal_notes' => $data['internal_notes'] ?? null,
            ]);
            $quote->forceFill([
                'store_id' => $store->id, 'number' => $seq['formatted'], 'year' => $seq['year'], 'sequence' => $seq['number'],
                'created_by' => $user->id,
            ])->save();
            $quote->setRelation('store', $store);

            $this->lines->sync($quote, $lines);

            return $quote->refresh();
        });
    }

    public function update(Quote $quote, array $data, array $lines): Quote
    {
        if (! $quote->isEditable()) {
            throw ValidationException::withMessages(['quote' => 'Ce devis ne peut plus être modifié.']);
        }

        return DB::transaction(function () use ($quote, $data, $lines) {
            $quote->fill($data)->save();
            $this->lines->sync($quote, $lines);

            return $quote->refresh();
        });
    }

    /** Devis en un clic depuis la grille de tarifs. */
    public function fromRepairPrices(Ticket $ticket, array $repairPriceIds, User $user): Quote
    {
        $prices = RepairPrice::whereIn('id', $repairPriceIds)->get();
        if ($prices->isEmpty()) {
            throw ValidationException::withMessages(['repair_prices' => 'Choisissez au moins un tarif.']);
        }
        $ticket->loadMissing(['customer', 'device', 'store']);
        $mode = $ticket->customer->type === 'company' ? 'net' : 'gross';
        $store = $ticket->store;

        $lines = $prices->map(fn (RepairPrice $p) => [
            'product_id' => $p->product_id,
            'product_type' => 'service',
            'description' => trim("{$p->label} — {$ticket->device->label}"),
            'quantity' => 1,
            'unit_price' => DocumentCalculator::convertUnitPrice((string) $p->price, VatRates::rate($store, $p->vat_code), 'gross', $mode),
            'vat_code' => $p->vat_code,
        ])->all();

        return $this->create([
            'customer_id' => $ticket->customer_id, 'ticket_id' => $ticket->id, 'price_mode' => $mode,
            'title' => "Réparation {$ticket->device->label}",
        ], $lines, $store, $user);
    }

    public function duplicate(Quote $quote, User $user): Quote
    {
        $quote->loadMissing(['lines', 'store']);

        return $this->create([
            'customer_id' => $quote->customer_id, 'ticket_id' => $quote->ticket_id, 'price_mode' => $quote->price_mode,
            'vat_regime' => $quote->vat_regime, 'title' => $quote->title, 'notes' => $quote->notes,
        ], DocumentLines::export($quote), $quote->store, $user);
    }

    /** Envoie le devis par e-mail (PDF joint + lien d'acceptation en ligne) et le passe en « envoyé ». */
    public function send(Quote $quote, User $user): bool
    {
        if ($quote->lines()->count() === 0) {
            throw ValidationException::withMessages(['quote' => 'Ajoutez au moins une ligne avant d\'envoyer le devis.']);
        }
        if (! in_array($quote->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['quote' => 'Ce devis a déjà reçu une réponse.']);
        }

        $quote->forceFill(['status' => 'sent', 'sent_at' => now()])->save();
        $quote->loadMissing(['customer', 'store']);

        $online = app(FeatureManager::class)->enabled('quotes');
        $path = $this->pdf->stored($quote);
        $sent = CustomerMailer::send($quote->customer, $quote->store, [
            'subject' => "Votre devis {$quote->number} — {$quote->store->name}",
            'lines' => array_values(array_filter([
                'Veuillez trouver ci-joint notre devis '.$quote->number.' d\'un montant de '.number_format((float) $quote->total_gross, 2, ',', ' ').' € TVAC.',
                $quote->valid_until ? 'Il est valable jusqu\'au '.$quote->valid_until->format('d/m/Y').'.' : null,
                $online ? 'Vous pouvez l\'accepter ou le refuser en ligne en un clic :' : 'Merci de nous faire part de votre décision.',
            ])),
            'action_label' => $online ? 'Voir et accepter le devis' : null,
            'action_url' => $online ? route('portal.quote', $quote->public_token) : null,
            'attachment_path' => $path,
            'attachment_name' => PdfRenderer::filename($quote),
        ]);

        $this->audit->log('quotes.sent', $quote, null, ['emailed' => $sent]);

        return $sent;
    }

    /** Acceptation (par le client en ligne, ou notée par le magasin). */
    public function accept(Quote $quote, string $name, ?string $signature, ?string $ip, ?User $user = null): Quote
    {
        if (! in_array($quote->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['quote' => 'Ce devis n\'est plus en attente de réponse.']);
        }
        if (! $user && ! $quote->canBeAnswered()) {
            throw ValidationException::withMessages(['quote' => 'Ce devis a expiré. Contactez le magasin.']);
        }

        $path = null;
        if ($signature) {
            $path = $this->storeSignature($quote, $signature);
        }

        $quote->forceFill([
            'status' => 'accepted', 'accepted_at' => now(), 'accepted_by_name' => $name,
            'accepted_ip' => $ip, 'signature_path' => $path,
        ])->save();

        $this->audit->log('quotes.accepted', $quote, null, ['by' => $name, 'online' => $user === null]);
        $this->noteOnTicket($quote, $user
            ? "Devis {$quote->number} accepté par {$name} (noté par {$user->name})."
            : "Devis {$quote->number} accepté en ligne par {$name}.");

        return $quote;
    }

    public function refuse(Quote $quote, ?string $reason, ?User $user = null): Quote
    {
        if (! in_array($quote->status, ['draft', 'sent'], true)) {
            throw ValidationException::withMessages(['quote' => 'Ce devis n\'est plus en attente de réponse.']);
        }
        $quote->forceFill(['status' => 'refused', 'refused_at' => now(), 'refusal_reason' => $reason])->save();
        $this->audit->log('quotes.refused', $quote, null, ['reason' => $reason, 'online' => $user === null]);
        $this->noteOnTicket($quote, "Devis {$quote->number} refusé".($user ? '' : ' en ligne').($reason ? " : « {$reason} »" : '.'));

        return $quote;
    }

    private function noteOnTicket(Quote $quote, string $message): void
    {
        if ($quote->ticket_id && $quote->ticket) {
            $quote->ticket->notes()->create(['type' => 'system', 'body' => $message, 'author_name' => 'Système']);
        }
    }

    private function storeSignature(Quote $quote, string $dataUrl): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw ValidationException::withMessages(['signature' => 'Signature invalide.']);
        }
        $binary = base64_decode($m[1], true);
        if ($binary === false || strlen($binary) > 1_000_000 || ! str_starts_with($binary, "\x89PNG")) {
            throw ValidationException::withMessages(['signature' => 'Signature invalide.']);
        }
        $path = "quotes/{$quote->organization_id}/{$quote->id}/signature-".now()->format('YmdHis').'.png';
        Storage::disk('local')->put($path, $binary);

        return $path;
    }
}
