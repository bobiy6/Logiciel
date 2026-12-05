<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TicketAttachment extends Model
{
    use BelongsToOrganization;

    public const KINDS = ['intake' => 'Photo de dépôt', 'photo' => 'Photo', 'document' => 'Document'];

    protected $fillable = ['ticket_id', 'user_id', 'kind', 'path', 'original_name', 'mime', 'size', 'visible_to_customer'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['visible_to_customer' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (TicketAttachment $a) => Storage::disk('local')->delete($a->path));
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime, 'image/');
    }
}
