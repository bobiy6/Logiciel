<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Features\FeatureRegistry;
use App\Modules\Core\Models\FeatureFlag;
use App\Modules\Core\Tenancy\TenantContext;
use InvalidArgumentException;

/**
 * Options activables de l'organisation courante.
 */
class FeatureManager
{
    /** @var array<string, bool>|null */
    private ?array $cache = null;

    private ?int $cachedFor = null;

    public function enabled(string $key): bool
    {
        if (! FeatureRegistry::exists($key)) {
            throw new InvalidArgumentException("Option inconnue : {$key}");
        }

        return $this->all()[$key];
    }

    /** @return array<string, bool> */
    public function all(): array
    {
        $orgId = app(TenantContext::class)->organizationId();

        if ($this->cache === null || $this->cachedFor !== $orgId) {
            $stored = FeatureFlag::query()->pluck('enabled', 'key')->all();
            $this->cache = [];
            foreach (FeatureRegistry::all() as $key => $def) {
                $this->cache[$key] = (bool) ($stored[$key] ?? $def['default']);
            }
            $this->cachedFor = $orgId;
        }

        return $this->cache;
    }

    public function set(string $key, bool $enabled): void
    {
        if (! FeatureRegistry::exists($key)) {
            throw new InvalidArgumentException("Option inconnue : {$key}");
        }

        FeatureFlag::query()->updateOrCreate(['key' => $key], ['enabled' => $enabled]);
        $this->cache = null;
    }

    public function flush(): void
    {
        $this->cache = null;
    }
}
