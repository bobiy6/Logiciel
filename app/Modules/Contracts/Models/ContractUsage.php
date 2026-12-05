<?php

namespace App\Modules\Contracts\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Workshop\Models\Ticket;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Temps consommé sur un contrat (intervention, ticket clôturé). */
class ContractUsage extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['contract_id', 'ticket_id', 'used_on', 'minutes', 'description', 'user_id'];

    protected function casts(): array
    {
        return ['used_on' => 'date', 'minutes' => 'integer'];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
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
