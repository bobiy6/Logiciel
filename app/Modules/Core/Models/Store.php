<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Countries\CountryPack;
use App\Modules\Core\Countries\CountryRegistry;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Database\Factories\StoreFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

#[UseFactory(StoreFactory::class)]
class Store extends Model
{
    use Auditable, BelongsToOrganization, HasFactory, SoftDeletes;

    protected $attributes = ['is_active' => true, 'vat_subject' => true];

    protected $fillable = [
        'code', 'name', 'country_code', 'legal_name', 'legal_form', 'company_number', 'vat_number',
        'vat_subject', 'email', 'phone', 'website', 'street', 'postal_code', 'city', 'legal',
        'locale', 'timezone', 'currency', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'legal' => 'array',
            'vat_subject' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Store $store) {
            // Le pays détermine les règles comptables appliquées : il est figé à la création.
            if ($store->isDirty('country_code')) {
                throw new LogicException('Le pays d\'un magasin ne peut pas être modifié après sa création.');
            }
        });
    }

    public function country(): CountryPack
    {
        return app(CountryRegistry::class)->get($this->country_code);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function auditLabel(): string
    {
        return "{$this->name} ({$this->code})";
    }
}
