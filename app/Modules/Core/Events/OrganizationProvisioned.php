<?php

namespace App\Modules\Core\Events;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Models\Store;

/**
 * Émis (dans le contexte de la nouvelle organisation) après sa création : chaque module
 * y crée ses données de départ (statuts de tickets, modèles, etc.).
 */
class OrganizationProvisioned
{
    public function __construct(public readonly Organization $organization, public readonly Store $store) {}
}
