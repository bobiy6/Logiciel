<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\TenantContext;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Organisation = société cliente du logiciel (locataire). Racine de la séparation des données.
 */
#[UseFactory(OrganizationFactory::class)]
class Organization extends Model
{
    use Auditable, HasFactory;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'slug', 'email', 'phone', 'default_country', 'locale', 'timezone', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Une organisation ne voit qu'elle-même : même filtrage fail-closed que les modèles métier.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $query) {
            $context = app(TenantContext::class);
            if ($context->isBypassed()) {
                return;
            }
            $context->hasTenant()
                ? $query->whereKey($context->organizationId())
                : $query->whereRaw('1 = 0');
        });
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function auditLabel(): string
    {
        return $this->name;
    }
}
