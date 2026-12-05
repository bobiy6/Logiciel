<?php

namespace App\Modules\Workshop\Services;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Models\Store;
use App\Modules\Core\Models\User;
use App\Modules\Core\Sequences\SequenceGenerator;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Workshop\Events\TicketClosed;
use App\Modules\Workshop\Events\TicketStatusChanged;
use App\Modules\Workshop\Models\Ticket;
use App\Modules\Workshop\Models\TicketNote;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Models\TicketStatusChange;
use App\Modules\Workshop\Notifications\CustomerTicketMessage;
use App\Modules\Workshop\Support\WorkshopSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class TicketService
{
    public function __construct(
        private readonly SequenceGenerator $sequences,
        private readonly AuditLogger $audit,
        private readonly FeatureManager $features,
    ) {}

    /**
     * Crée un ticket avec un numéro sans trou (par magasin et par année).
     */
    public function create(array $data, Store $store, User $user): Ticket
    {
        return DB::transaction(function () use ($data, $store, $user) {
            $seq = $this->sequences->next('ticket', $store);

            $ticket = new Ticket($data);
            $ticket->store_id = $store->id;
            $ticket->number = $seq['formatted'];
            $ticket->year = $seq['year'];
            $ticket->sequence = $seq['number'];
            $ticket->created_by = $user->id;
            $ticket->status_id ??= TicketStatus::defaultStatus()->id;
            if (($data['unlock_type'] ?? 'none') === 'none') {
                $ticket->unlock_code = null;
            }

            // Retour sous garantie : lien automatique avec la réparation d'origine.
            if ($parent = $ticket->device?->activeWarrantyTicket()) {
                $ticket->is_warranty = true;
                $ticket->warranty_parent_id = $parent->id;
            }

            $ticket->save();

            TicketStatusChange::create(['ticket_id' => $ticket->id, 'to_status_id' => $ticket->status_id, 'user_id' => $user->id]);

            return $ticket;
        });
    }

    /**
     * Change le statut, historise, prévient le client si le statut le prévoit.
     */
    public function changeStatus(Ticket $ticket, TicketStatus $status, ?User $user, ?bool $notify = null): Ticket
    {
        if ($ticket->status_id === $status->id) {
            return $ticket;
        }

        return DB::transaction(function () use ($ticket, $status, $user, $notify) {
            $from = $ticket->status_id;
            $ticket->status_id = $status->id;

            if ($status->is_ready && ! $ticket->ready_at) {
                $ticket->ready_at = now();
                $ticket->reminder_stage = 0;
            }
            if (! $status->is_ready && ! $status->is_closed) {
                $ticket->ready_at = null;
            }

            $wasClosed = (bool) $ticket->closed_at;
            if ($status->is_closed) {
                if ($status->id === TicketStatus::pickupStatus()?->id) {
                    $ticket->picked_up_at ??= now();
                }
                $this->close($ticket);
            } else {
                $ticket->closed_at = null;
            }

            $ticket->save();

            if ($status->is_closed && ! $wasClosed) {
                TicketClosed::dispatch($ticket, (bool) $ticket->picked_up_at);
            }

            $shouldNotify = ($notify ?? $status->notify_customer) && ! $status->is_closed;
            $notified = $shouldNotify && $this->notifyCustomer($ticket->fresh(['customer', 'device', 'status', 'store']), $status->customer_message
                ?: "Le statut de votre réparation a changé : {$status->name}.");

            TicketStatusChange::create([
                'ticket_id' => $ticket->id,
                'from_status_id' => $from,
                'to_status_id' => $status->id,
                'user_id' => $user?->id,
                'customer_notified' => $notified,
            ]);
            TicketStatusChanged::dispatch($ticket, $status, $notify);

            return $ticket;
        });
    }

    /**
     * Restitution de l'appareil au client (avec signature éventuelle).
     */
    public function pickup(Ticket $ticket, ?string $signatureDataUrl, User $user): Ticket
    {
        $status = TicketStatus::pickupStatus();
        if (! $status) {
            throw ValidationException::withMessages(['status' => 'Aucun statut « clôturé » n\'est défini.']);
        }

        if ($signatureDataUrl) {
            $ticket->pickup_signature_path = $this->storeSignature($ticket, $signatureDataUrl, 'pickup');
        }
        $ticket->picked_up_at = now();
        $ticket->save();

        $this->changeStatus($ticket, $status, $user, false);
        $this->audit->log('tickets.picked_up', $ticket, null, ['signed' => (bool) $signatureDataUrl]);

        return $ticket;
    }

    /**
     * Clôture : efface le code de déverrouillage et démarre la garantie.
     */
    private function close(Ticket $ticket): void
    {
        $ticket->closed_at ??= now();
        if ($ticket->hasUnlockCode()) {
            $ticket->unlock_code = null;
            $ticket->unlock_type = 'none';
        }
        $days = (int) WorkshopSettings::get('warranty_days');
        if ($ticket->picked_up_at && $days > 0 && ! $ticket->warranty_until) {
            $ticket->warranty_until = now()->addDays($days)->toDateString();
        }
    }

    public function storeSignature(Ticket $ticket, string $dataUrl, string $kind): string
    {
        if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw ValidationException::withMessages(['signature' => 'Signature invalide.']);
        }
        $binary = base64_decode($m[1], true);
        if ($binary === false || strlen($binary) > 1_000_000 || ! str_starts_with($binary, "\x89PNG")) {
            throw ValidationException::withMessages(['signature' => 'Signature invalide.']);
        }
        $path = "tickets/{$ticket->organization_id}/{$ticket->id}/signature-{$kind}-".now()->format('YmdHis').'.png';
        Storage::disk('local')->put($path, $binary);

        return $path;
    }

    /**
     * Message libre au client (copié dans le fil du ticket).
     */
    public function messageCustomer(Ticket $ticket, string $body, User $user): TicketNote
    {
        $note = $ticket->notes()->create(['user_id' => $user->id, 'type' => 'to_customer', 'body' => $body, 'author_name' => $user->name]);

        if ($this->notifyCustomer($ticket->loadMissing(['customer', 'device', 'status', 'store']), $body, 'Message concernant votre réparation')) {
            $note->update(['emailed_at' => now()]);
        }

        return $note;
    }

    public function notifyCustomer(Ticket $ticket, string $message, ?string $subject = null): bool
    {
        $customer = $ticket->customer;
        if (! $customer?->email || ! $customer->accepts_email) {
            return false;
        }

        $store = $ticket->store;
        Notification::route('mail', [$customer->email => $customer->display_name])->notify(new CustomerTicketMessage([
            'subject' => ($subject ?? 'Suivi de votre réparation')." — {$ticket->number}",
            'greeting' => 'Bonjour '.($customer->first_name ?: $customer->display_name).',',
            'lines' => preg_split("/\r?\n/", $message),
            'ticket_number' => $ticket->number,
            'device' => $ticket->device?->label ?? '',
            'status' => $ticket->status?->name ?? '',
            'portal_url' => $this->features->enabled('portal') ? route('portal.show', $ticket->public_token) : null,
            'store_name' => $store?->name ?? config('app.name'),
            'store_phone' => $store?->phone,
            'store_email' => $store?->email,
        ]));

        return true;
    }
}
