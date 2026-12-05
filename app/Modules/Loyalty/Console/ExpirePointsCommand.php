<?php

namespace App\Modules\Loyalty\Console;

use App\Modules\Core\Models\Organization;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Loyalty\Services\PointsService;
use Illuminate\Console\Command;

class ExpirePointsCommand extends Command
{
    protected $signature = 'points:expire';

    protected $description = "Fait expirer les points plus anciens que la durée choisie (si l'expiration est activée)";

    public function handle(TenantContext $context): int
    {
        $organizations = $context->withoutTenant(fn () => Organization::query()->get());
        foreach ($organizations as $organization) {
            $context->run($organization, function () use ($organization) {
                if (! app(FeatureManager::class)->enabled('points')) {
                    return;
                }
                $count = app(PointsService::class)->expire();
                if ($count) {
                    $this->info("{$organization->name} : points expirés pour {$count} client(s).");
                }
            });
        }

        return self::SUCCESS;
    }
}
