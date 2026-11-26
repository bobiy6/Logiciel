<?php

namespace App\Modules\Core\Tenancy;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Store;
use Closure;

/**
 * Contexte d'exécution courant : organisation (locataire) et magasin actifs.
 *
 * Principe « fail-closed » : tant qu'aucune organisation n'est définie, les modèles
 * qui utilisent BelongsToOrganization ne renvoient aucune ligne. Le seul moyen de lire
 * toutes les organisations est withoutTenant(), réservé à la console et à l'installation.
 */
class TenantContext
{
    private ?int $organizationId = null;

    private ?Organization $organization = null;

    private ?int $storeId = null;

    private bool $bypass = false;

    public function set(Organization|int|null $organization): void
    {
        if ($organization instanceof Organization) {
            $this->organization = $organization;
            $this->organizationId = $organization->getKey();
        } else {
            $this->organization = null;
            $this->organizationId = $organization;
        }

        $this->storeId = null;

        // Les grades (spatie/laravel-permission) sont rattachés à l'organisation.
        setPermissionsTeamId($this->organizationId);
    }

    public function setStore(Store|int|null $store): void
    {
        $this->storeId = $store instanceof Store ? $store->getKey() : $store;
    }

    public function clear(): void
    {
        $this->set(null);
    }

    public function organizationId(): ?int
    {
        return $this->organizationId;
    }

    public function organization(): ?Organization
    {
        if ($this->organization === null && $this->organizationId !== null) {
            $this->organization = Organization::find($this->organizationId);
        }

        return $this->organization;
    }

    public function storeId(): ?int
    {
        return $this->storeId;
    }

    public function store(): ?Store
    {
        return $this->storeId ? Store::find($this->storeId) : null;
    }

    public function hasTenant(): bool
    {
        return $this->organizationId !== null;
    }

    public function isBypassed(): bool
    {
        return $this->bypass;
    }

    /**
     * Exécute un bloc dans le contexte d'une organisation, puis restaure le contexte précédent.
     */
    public function run(Organization|int $organization, Closure $callback): mixed
    {
        $previous = [$this->organizationId, $this->organization, $this->storeId];
        $this->set($organization);

        try {
            return $callback();
        } finally {
            [$this->organizationId, $this->organization, $this->storeId] = $previous;
            setPermissionsTeamId($this->organizationId);
        }
    }

    /**
     * Désactive le filtre par organisation pour la durée du bloc (console, installation, plateforme).
     */
    public function withoutTenant(Closure $callback): mixed
    {
        $previous = $this->bypass;
        $this->bypass = true;

        try {
            return $callback();
        } finally {
            $this->bypass = $previous;
        }
    }
}
