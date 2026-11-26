<?php

namespace App\Modules\Core\Tenancy;

use App\Modules\Core\Models\Organization;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * À utiliser sur tout modèle métier : filtre automatique par organisation et
 * remplissage automatique de organization_id à la création.
 *
 * @property int $organization_id
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);

        static::creating(function ($model) {
            $context = app(TenantContext::class);

            if (empty($model->organization_id)) {
                if (! $context->hasTenant()) {
                    throw new LogicException(sprintf(
                        'Impossible de créer %s sans organisation courante.',
                        class_basename($model)
                    ));
                }
                $model->organization_id = $context->organizationId();
            } elseif ($context->hasTenant() && ! $context->isBypassed()
                && (int) $model->organization_id !== $context->organizationId()) {
                throw new LogicException('Tentative d\'écriture dans une autre organisation.');
            }
        });

        static::updating(function ($model) {
            if ($model->isDirty('organization_id') && $model->getOriginal('organization_id') !== null) {
                throw new LogicException('Le rattachement à une organisation ne peut pas être modifié.');
            }
        });
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
