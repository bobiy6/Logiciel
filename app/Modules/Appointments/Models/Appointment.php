<?php

namespace App\Modules\Appointments\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use App\Modules\Workshop\Models\Customer;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Rendez-vous en magasin (pris en ligne ou par l'équipe). */
class Appointment extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore;

    public const STATUSES = ['confirmed' => 'Confirmé', 'done' => 'Honoré', 'no_show' => 'Absent', 'cancelled' => 'Annulé'];

    protected $fillable = ['store_id', 'customer_id', 'name', 'email', 'phone', 'accepts_sms', 'reason', 'device', 'message', 'internal_notes', 'starts_at', 'ends_at'];

    protected $hidden = ['public_token', 'internal_notes'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'reminder_sent_at' => 'datetime', 'cancelled_at' => 'datetime', 'accepts_sms' => 'boolean'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function isCancellable(): bool
    {
        return $this->status === 'confirmed' && $this->starts_at->isFuture();
    }

    public function auditLabel(): string
    {
        return "Rendez-vous {$this->name} ({$this->starts_at->format('d/m/Y H:i')})";
    }
}
