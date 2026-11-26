<?php

namespace App\Modules\Core;

use App\Modules\Core\Audit\AuditLogger;
use App\Modules\Core\Countries\CountryRegistry;
use App\Modules\Core\Services\FeatureManager;
use App\Modules\Core\Tenancy\TenantContext;
use App\Modules\Core\Tenancy\TenantUserProvider;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(FeatureManager::class);
        $this->app->singleton(AuditLogger::class);
        $this->app->singleton(CountryRegistry::class, fn () => new CountryRegistry(config('countries.packs')));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Auth::provider('tenant-eloquent', fn ($app, array $config) => new TenantUserProvider($app['hash'], $config['model']));

        // Un job ne doit jamais hériter du contexte d'organisation du job précédent.
        Event::listen(JobProcessed::class, fn () => app(TenantContext::class)->clear());

        if ($this->app->runningInConsole()) {
            $this->commands([
                Console\InstallCommand::class,
                Console\SyncPermissionsCommand::class,
                Console\VerifyAuditCommand::class,
                Console\MailTestCommand::class,
            ]);
        }
    }
}
