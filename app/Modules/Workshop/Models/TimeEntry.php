<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TimeEntry extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['ticket_id', 'user_id', 'started_at', 'ended_at', 'minutes', 'note'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (TimeEntry $entry) {
            if ($entry->ended_at && $entry->started_at && $entry->isDirty('ended_at')) {
                $entry->minutes = max(1, (int) round($entry->started_at->diffInSeconds($entry->ended_at) / 60));
            }
        });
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
