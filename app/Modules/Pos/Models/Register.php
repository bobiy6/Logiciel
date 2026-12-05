<?php

namespace App\Modules\Pos\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Core\Tenancy\BelongsToStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Caisse physique d'un magasin. */
class Register extends Model
{
    use Auditable, BelongsToOrganization, BelongsToStore;

    protected $fillable = ['store_id', 'name', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(RegisterSession::class);
    }

    public function openSession(): HasOne
    {
        return $this->hasOne(RegisterSession::class)->where('status', 'open');
    }

    public function auditLabel(): string
    {
        return "Caisse {$this->name}";
    }
}
