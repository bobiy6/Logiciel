<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Notifications\ResetPasswordNotification;
use App\Modules\Core\Permissions\DefaultRoles;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[UseFactory(UserFactory::class)]
class User extends Authenticatable
{
    use Auditable, BelongsToOrganization, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = ['name', 'email', 'password', 'is_active', 'locale', 'current_store_id', 'theme'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['is_active' => true];

    /** Champs jamais copiés dans le journal d'audit. */
    protected array $auditExclude = ['password', 'remember_token', 'last_login_at', 'theme'];

    /** Thèmes de l'interface proposés dans « Mon compte ». */
    public const THEMES = ['light' => 'Clair', 'anthracite' => 'Anthracite', 'night' => 'Bleu nuit'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::make(set: fn (string $value) => mb_strtolower(trim($value)));
    }

    public function stores(): BelongsToMany
    {
        return $this->belongsToMany(Store::class);
    }

    public function currentStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'current_store_id');
    }

    public function isManager(): bool
    {
        return $this->hasRole(DefaultRoles::MANAGER);
    }

    /**
     * Magasins accessibles : tous pour un manager, sinon ceux qui lui sont assignés.
     *
     * @return Collection<int, Store>
     */
    public function accessibleStores(): Collection
    {
        $query = $this->isManager() ? Store::query() : $this->stores();

        return $query->where('stores.is_active', true)->orderBy('stores.name')->get();
    }

    public function canAccessStore(Store|int $store): bool
    {
        $id = $store instanceof Store ? $store->getKey() : $store;

        return $this->accessibleStores()->contains('id', $id);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function auditLabel(): string
    {
        return "{$this->name} <{$this->email}>";
    }
}
