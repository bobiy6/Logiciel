<?php

namespace App\Modules\Workshop\Models;

use App\Modules\Core\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Device extends Model
{
    use BelongsToOrganization, SoftDeletes;

    public const TYPES = [
        'smartphone' => 'Smartphone',
        'tablet' => 'Tablette',
        'laptop' => 'Ordinateur portable',
        'desktop' => 'Ordinateur fixe',
        'console' => 'Console de jeux',
        'watch' => 'Montre connectée',
        'printer' => 'Imprimante',
        'other' => 'Autre',
    ];

    protected $fillable = ['customer_id', 'type', 'brand', 'model', 'serial_number', 'imei', 'color', 'notes'];

    protected $appends = ['label'];

    protected static function booted(): void
    {
        static::saving(function (Device $device) {
            $device->serial_number = $device->serial_number ? mb_strtoupper(preg_replace('/\s+/', '', $device->serial_number)) : null;
            $device->imei = $device->imei ? preg_replace('/\D+/', '', $device->imei) : null;
        });
    }

    protected function label(): Attribute
    {
        return Attribute::get(fn () => trim(($this->brand ?? '').' '.($this->model ?? '')) ?: (self::TYPES[$this->type] ?? 'Appareil'));
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function scopeIdentifier(Builder $query, string $term): Builder
    {
        $serial = mb_strtoupper(preg_replace('/\s+/', '', $term));
        $digits = preg_replace('/\D+/', '', $term);

        return $query->where(function (Builder $q) use ($serial, $digits) {
            $q->where('serial_number', 'like', "%{$serial}%");
            if (strlen($digits) >= 4) {
                $q->orWhere('imei', 'like', "%{$digits}%");
            }
        });
    }

    /** Ticket clôturé le plus récent dont la garantie court encore. */
    public function activeWarrantyTicket(): ?Ticket
    {
        return $this->tickets()
            ->whereNotNull('warranty_until')
            ->whereDate('warranty_until', '>=', now()->toDateString())
            ->latest('closed_at')
            ->first();
    }
}
