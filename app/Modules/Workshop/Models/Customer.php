<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use Auditable, BelongsToOrganization, SoftDeletes;

    public const TYPES = ['individual' => 'Particulier', 'company' => 'Entreprise'];

    protected $fillable = [
        'type', 'first_name', 'last_name', 'company_name', 'legal_form', 'company_number', 'vat_number', 'email', 'billing_email', 'phone', 'mobile',
        'street', 'postal_code', 'city', 'country_code', 'notes', 'accepts_email', 'accepts_sms',
        'accepts_marketing', 'source',
    ];

    protected $attributes = ['type' => 'individual', 'accepts_email' => true, 'accepts_sms' => false, 'accepts_marketing' => false];

    protected $appends = ['display_name'];

    protected function casts(): array
    {
        return ['accepts_email' => 'boolean', 'accepts_sms' => 'boolean', 'accepts_marketing' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (Customer $customer) {
            $customer->email = $customer->email ? mb_strtolower(trim($customer->email)) : null;
            $customer->phone_normalized = self::normalizePhone($customer->phone ?: $customer->mobile);
        });
    }

    public static function normalizePhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone);
        // 0032 / 0033 → 32 / 33 ; 04xx (BE) / 06xx (FR) gardent leur forme locale sans le 0.
        $digits = preg_replace('/^00/', '', $digits);
        $digits = preg_replace('/^(32|33)0?/', '', $digits);

        return ltrim($digits, '0') ?: null;
    }

    protected function displayName(): Attribute
    {
        return Attribute::get(function () {
            $person = trim(($this->first_name ?? '').' '.($this->last_name ?? ''));
            if ($this->type === 'company' && $this->company_name) {
                return $person ? "{$this->company_name} ({$person})" : $this->company_name;
            }

            return $person ?: ($this->company_name ?? 'Client sans nom');
        });
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($term)).'%';
        $phone = self::normalizePhone($term);

        return $query->where(function (Builder $q) use ($like, $phone) {
            $q->whereRaw('lower(first_name) like ?', [$like])
                ->orWhereRaw('lower(last_name) like ?', [$like])
                ->orWhereRaw("lower(coalesce(first_name,'') || ' ' || coalesce(last_name,'')) like ?", [$like])
                ->orWhereRaw("lower(coalesce(last_name,'') || ' ' || coalesce(first_name,'')) like ?", [$like])
                ->orWhereRaw('lower(company_name) like ?', [$like])
                ->orWhereRaw('lower(email) like ?', [$like]);
            if ($phone && strlen($phone) >= 4) {
                $q->orWhere('phone_normalized', 'like', "%{$phone}%");
            }
        });
    }

    public function auditLabel(): string
    {
        return $this->display_name;
    }
}
