<?php

namespace App\Modules\Workshop;

use App\Modules\Core\Events\OrganizationProvisioned;
use App\Modules\Workshop\Models\TicketStatus;
use App\Modules\Workshop\Support\WorkshopDashboard;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Atelier (phase 2) : clients, appareils, tickets, portail client.
 */
class WorkshopServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([WorkshopDashboard::class], 'dashboard.widgets');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');

        Route::middleware('web')->group(__DIR__.'/routes.php');

        Event::listen(OrganizationProvisioned::class, fn () => TicketStatus::ensureDefaults());

        if ($this->app->runningInConsole()) {
            $this->commands([Console\SendPickupRemindersCommand::class]);
        }
    }
}
