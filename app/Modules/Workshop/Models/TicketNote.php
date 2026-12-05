<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketNote extends Model
{
    use BelongsToOrganization;

    /** Types visibles par le client sur le portail (les notes internes ne le sont JAMAIS). */
    public const PUBLIC_TYPES = ['to_customer', 'from_customer'];

    protected $fillable = ['ticket_id', 'user_id', 'type', 'body', 'author_name', 'emailed_at'];

    protected function casts(): array
    {
        return ['emailed_at' => 'datetime'];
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
