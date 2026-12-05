<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Audit\Auditable;
use App\Modules\Core\Tenancy\BelongsToOrganization;
use App\Modules\Workshop\Models\Device;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Grille de tarifs : « Remplacement écran — Apple iPhone 13 = 129 € ».
 */
class RepairPrice extends Model
{
    use Auditable, BelongsToOrganization;

    protected $fillable = ['device_type', 'brand', 'model', 'label', 'price', 'vat_code', 'duration_minutes', 'product_id', 'is_active'];

    protected $attributes = ['vat_code' => 'standard', 'is_active' => true];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'is_active' => 'boolean', 'duration_minutes' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** Tarifs applicables à un appareil : même marque, puis modèle exact ou « tous modèles ». */
    public function scopeForDevice(Builder $query, Device $device): Builder
    {
        return $query->where('is_active', true)
            ->whereRaw('lower(brand) = ?', [mb_strtolower((string) $device->brand)])
            ->where(fn (Builder $q) => $q->whereNull('model')->orWhereRaw('lower(model) = ?', [mb_strtolower((string) $device->model)]))
            ->where(fn (Builder $q) => $q->whereNull('device_type')->orWhere('device_type', $device->type))
            ->orderByRaw('model IS NULL')->orderBy('label');
    }

    public function auditLabel(): string
    {
        return trim("{$this->label} — {$this->brand} {$this->model}");
    }
}
