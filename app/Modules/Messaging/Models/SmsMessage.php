<?php

namespace App\Modules\Messaging\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Journal des SMS / WhatsApp envoyés. */
class SmsMessage extends Model
{
    use BelongsToOrganization;

    public const KINDS = ['status' => 'Statut', 'manual' => 'Manuel', 'review' => 'Avis', 'appointment' => 'Rendez-vous', 'test' => 'Test'];

    public const STATUSES = ['queued' => 'En attente', 'sent' => 'Envoyé', 'failed' => 'Échec'];

    protected $fillable = ['store_id', 'customer_id', 'ticket_id', 'kind', 'channel', 'to', 'body', 'status', 'provider', 'provider_id', 'error', 'user_id', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
