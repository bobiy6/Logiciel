<?php

namespace App\Modules\Contracts;

use App\Modules\Contracts\Listeners\SyncContractUsage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Module Contrats (phase 5) : maintenance et assistance, période et prix, heures incluses
 * et consommation (tickets rattachés), reconduction, alertes « bientôt expiré », PDF, portail.
 */
class ContractsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/Migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'contracts');
        Event::subscribe(SyncContractUsage::class);
        Route::middleware('web')->group(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\ProcessContractsCommand::class]);
        }
    }
}
